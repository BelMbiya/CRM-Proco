import { ApiError } from "./errors";

/**
 * Mode maintenance (US-4.4) : l'API répond 503 « service-unavailable » pendant `php artisan down`.
 * Un seul état partagé (Observer) : la première 503 affiche l'écran de maintenance, la première
 * réponse réussie le retire. Évite une cascade de messages d'erreur écran par écran.
 */
type Listener = () => void;

let active = false;
const listeners = new Set<Listener>();

function emit(next: boolean) {
  if (active === next) return;
  active = next;
  listeners.forEach((listener) => listener());
}

export const maintenance = {
  subscribe(listener: Listener): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
  },
  isActive: (): boolean => active,
  /** Serveur : jamais en maintenance au rendu initial (l'état se découvre côté client). */
  isActiveOnServer: (): boolean => false,
  /** À appeler sur chaque erreur d'API : n'agit que sur une 503 de maintenance. */
  report(error: unknown): void {
    if (error instanceof ApiError && error.status === 503 && error.is("service-unavailable")) emit(true);
  },
  /** À appeler sur chaque réponse réussie : l'API est revenue. */
  recovered(): void {
    emit(false);
  },
};
