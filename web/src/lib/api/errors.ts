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
};

export class ApiError extends Error {
  readonly status: number;
  readonly type: string | null;
  readonly slug: string;
  readonly title: string;
  readonly detail: string | null;
  readonly fieldErrors: FieldErrors;
  readonly retryAfterSeconds: number | null;

  constructor(init: {
    status: number;
    type?: string | null;
    slug: string;
    title: string;
    detail?: string | null;
    fieldErrors?: FieldErrors;
    retryAfterSeconds?: number | null;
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
  }

  static fromProblem(response: Response, body: unknown): ApiError {
    const problem = (body && typeof body === "object" ? body : {}) as ProblemBody;
    const retryAfter = Number.parseInt(response.headers.get("Retry-After") ?? "", 10);

    return new ApiError({
      status: response.status,
      type: problem.type ?? null,
      slug: problem.type?.split("/").pop() || `http-${response.status}`,
      title: problem.title ?? "Une erreur est survenue.",
      detail: problem.detail ?? null,
      fieldErrors: problem.errors ?? {},
      retryAfterSeconds: Number.isFinite(retryAfter) ? retryAfter : null,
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

  firstFieldError(field: string): string | undefined {
    return this.fieldErrors[field]?.[0];
  }
}

export function isApiError(value: unknown): value is ApiError {
  return value instanceof ApiError;
}
