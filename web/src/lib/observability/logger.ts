/**
 * Logger serveur JSON (US-4.2) : une ligne par événement sur stdout (stderr pour les erreurs),
 * lisible par journald, Loki ou jq, au même format logique que l'API (`request_id`, niveau, message).
 *
 * Sans dépendance : le volume (une ligne par page servie et par erreur) ne justifie pas pino.
 * Les valeurs sensibles sont masquées à toute profondeur, comme côté API.
 */
type Level = "debug" | "info" | "warn" | "error";
type Fields = Record<string, unknown>;

const MASK = "[masqué]";
const SENSITIVE_KEYS = new Set([
  "password",
  "password_confirmation",
  "current_password",
  "token",
  "secret",
  "authorization",
  "cookie",
  "set_cookie",
  "x_xsrf_token",
  "xsrf_token",
  "code",
  "otp",
  "recovery_codes",
  "idempotency_key",
]);
const MAX_DEPTH = 8;

function isSensitive(key: string): boolean {
  return SENSITIVE_KEYS.has(key.toLowerCase().replaceAll("-", "_"));
}

function serializeError(error: Error): Fields {
  const base: Fields = { name: error.name, message: error.message };
  const digest = (error as { digest?: unknown }).digest;
  if (typeof digest === "string") base.digest = digest;
  // Pile seulement en développement : en production elle révèle des chemins internes.
  if (process.env.NODE_ENV === "development" && error.stack) base.stack = error.stack;

  return base;
}

function sanitize(value: unknown, depth = 0): unknown {
  if (value instanceof Error) return serializeError(value);
  if (depth >= MAX_DEPTH || value === null || typeof value !== "object") return value;
  if (Array.isArray(value)) return value.map((item) => sanitize(item, depth + 1));

  return Object.fromEntries(
    Object.entries(value as Fields).map(([key, item]) => [key, isSensitive(key) ? MASK : sanitize(item, depth + 1)]),
  );
}

function write(level: Level, msg: string, fields: Fields = {}): void {
  const entry = { time: new Date().toISOString(), level, service: "web", msg, ...(sanitize(fields) as Fields) };
  // JSON.stringify échappe les retours à la ligne : une entrée = une ligne, jamais de ligne forgée.
  const line = `${JSON.stringify(entry)}\n`;

  (level === "error" || level === "warn" ? process.stderr : process.stdout).write(line);
}

export const log = {
  debug: (msg: string, fields?: Fields) => write("debug", msg, fields),
  info: (msg: string, fields?: Fields) => write("info", msg, fields),
  warn: (msg: string, fields?: Fields) => write("warn", msg, fields),
  error: (msg: string, fields?: Fields) => write("error", msg, fields),
};
