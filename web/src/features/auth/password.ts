/**
 * Règles de mot de passe affichées en direct (mêmes règles que l'API : App\Rules\PasswordPolicy).
 * Retour immédiat à l'utilisateur ; l'API reste juge (dont la vérification « mot de passe
 * compromis » HIBP, faisable seulement côté serveur sans exposer le mot de passe).
 */
export const PASSWORD_MIN = 12;
export const PASSWORD_MAX = 128;

export type PasswordCheck = { id: "length" | "identity" | "match" | "different"; label: string; ok: boolean };

function normalize(value: string): string {
  return value.normalize("NFKC").toLowerCase();
}

export function passwordChecks(
  password: string,
  { confirmation, email, name }: { confirmation: string; email?: string | null; name?: string | null },
): PasswordCheck[] {
  const candidate = normalize(password);
  const identities = [email ?? "", (email ?? "").split("@")[0] ?? "", name ?? ""]
    .map(normalize)
    .filter((value) => value.length >= 3);

  return [
    {
      id: "length",
      label: `Entre ${PASSWORD_MIN} et ${PASSWORD_MAX} caractères`,
      ok: password.length >= PASSWORD_MIN && password.length <= PASSWORD_MAX,
    },
    {
      id: "identity",
      label: "Ne contient ni votre e-mail ni votre nom",
      ok: password.length > 0 && !identities.some((identity) => candidate.includes(identity)),
    },
    { id: "match", label: "Les deux saisies sont identiques", ok: password.length > 0 && password === confirmation },
  ];
}

export function passwordAcceptable(checks: PasswordCheck[]): boolean {
  return checks.every((check) => check.ok);
}
