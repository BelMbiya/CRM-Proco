import { REQUEST_ID_HEADER, isAcceptableRequestId } from "@/lib/observability/request-id";

/**
 * Erreur d'API normalisée à partir d'un document RFC 9457 (application/problem+json).
 * Le `slug` (dernier segment de `type`) permet de réagir précisément sans analyser de texte :
 * ex. `two-factor-enrollment-required` → redirection vers l'enrôlement.
 */
export type FieldErrors = Record<string, string[]>;

type ProblemBody = {
  type?: string;
  title?: string;
  status?: number;
  detail?: string;
  errors?: FieldErrors;
  request_id?: unknown;
};

const STANDARD_MEMBERS = new Set(["type", "title", "status", "detail", "instance", "errors", "request_id"]);

export class ApiError extends Error {
  readonly status: number;
  readonly type: string | null;
  readonly slug: string;
  readonly title: string;
  readonly detail: string | null;
  readonly fieldErrors: FieldErrors;
  readonly retryAfterSeconds: number | null;
  /** Référence à transmettre au support : retrouve la requête dans les logs de l'API. */
  readonly requestId: string | null;
  /** Membres d'extension RFC 9457 (ex. `existing_customer_id`, `current_version`). */
  readonly extensions: Readonly<Record<string, unknown>>;

  constructor(init: {
    status: number;
    type?: string | null;
    slug: string;
    title: string;
    detail?: string | null;
    fieldErrors?: FieldErrors;
    retryAfterSeconds?: number | null;
    extensions?: Record<string, unknown>;
    requestId?: string | null;
  }) {
    super(init.detail ?? init.title);
    this.name = "ApiError";
    this.status = init.status;
    this.type = init.type ?? null;
    this.slug = init.slug;
    this.title = init.title;
    this.detail = init.detail ?? null;
    this.fieldErrors = init.fieldErrors ?? {};
    this.retryAfterSeconds = init.retryAfterSeconds ?? null;
    this.extensions = init.extensions ?? {};
    this.requestId = init.requestId ?? null;
  }

  static fromProblem(response: Response, body: unknown): ApiError {
    const problem = (body && typeof body === "object" ? body : {}) as ProblemBody;
    const retryAfter = Number.parseInt(response.headers.get("Retry-After") ?? "", 10);
    // Membres d'extension = tout ce qui n'est pas un membre standard RFC 9457.
    const extensions = Object.fromEntries(Object.entries(problem).filter(([key]) => !STANDARD_MEMBERS.has(key)));
    const candidate =
      typeof problem.request_id === "string" ? problem.request_id : response.headers.get(REQUEST_ID_HEADER);
    const requestId = isAcceptableRequestId(candidate) ? candidate : null;
    // Erreur serveur : le message affiché porte la référence que l'utilisateur transmet au support.
    const detail =
      response.status >= 500 && requestId
        ? `${problem.detail ?? problem.title ?? "Erreur du serveur."} Référence : ${requestId}`
        : (problem.detail ?? null);

    return new ApiError({
      status: response.status,
      type: problem.type ?? null,
      slug: problem.type?.split("/").pop() || `http-${response.status}`,
      title: problem.title ?? "Une erreur est survenue.",
      detail,
      fieldErrors: problem.errors ?? {},
      retryAfterSeconds: Number.isFinite(retryAfter) ? retryAfter : null,
      extensions,
      requestId,
    });
  }

  static network(): ApiError {
    return new ApiError({
      status: 0,
      slug: "network",
      title: "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez.",
    });
  }

  is(slug: string): boolean {
    return this.slug === slug;
  }

  /** Membre d'extension textuel (jamais d'objet arbitraire injecté dans l'interface). */
  extension(name: string): string | null {
    const value = this.extensions[name];

    return typeof value === "string" || typeof value === "number" ? String(value) : null;
  }

  firstFieldError(field: string): string | undefined {
    return this.fieldErrors[field]?.[0];
  }
}

export function isApiError(value: unknown): value is ApiError {
  return value instanceof ApiError;
}
