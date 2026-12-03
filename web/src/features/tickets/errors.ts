import { isApiError } from "@/lib/api/errors";

/**
 * Message d'échec d'une action sur un ticket, adapté à la cause. Les conflits (409/412) ont
 * déjà déclenché le rechargement de la fiche (voir api.ts) : on le dit à l'utilisateur.
 */
export function ticketActionError(error: unknown): string {
  if (!isApiError(error)) return "Une erreur inattendue est survenue.";

  switch (error.slug) {
    case "ticket-modified":
      return "Le ticket vient d'être modifié par quelqu'un d'autre : la fiche a été rechargée, vérifiez puis recommencez.";
    case "ticket-already-assigned":
      return "Un collègue vient de prendre ce ticket.";
    case "invalid-ticket-transition":
      return error.detail ?? "Cette action n'est plus possible dans l'état actuel du ticket.";
    default:
      return error.status === 403 ? "Vous n'avez pas le droit d'effectuer cette action." : error.message;
  }
}
