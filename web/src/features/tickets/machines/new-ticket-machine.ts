import type { Customer } from "@/features/customers/model";

/**
 * Parcours « nouvel appel » (machine à états, union discriminée + transition pure) :
 *
 *   identifier ──connu───▶ (sortie : fiche client et historique des plaintes)
 *       │
 *       └─inconnu─▶ créer la fiche ──créée──▶ détailler la plainte
 *
 *   ?client={ulid} (depuis la fiche client) ──▶ détailler la plainte
 *   changer de client : retour à « identifier » depuis n'importe quelle étape.
 *
 * Un appelant connu n'ouvre PAS directement un ticket : l'agent voit d'abord ses plaintes en
 * cours (souvent, il rappelle pour un ticket existant) et ne crée un ticket que si besoin.
 * Aucune combinaison incohérente n'est représentable (ex. « détailler » sans client).
 */
export type NewTicketState =
  | { step: "identify"; phone: string }
  | { step: "create-customer"; phone: string }
  | { step: "details"; customer: Customer };

export type NewTicketEvent =
  | { type: "CUSTOMER_SELECTED"; customer: Customer }
  | { type: "NOT_FOUND"; phone: string }
  | { type: "CUSTOMER_CREATED"; customer: Customer }
  | { type: "CHANGE_CUSTOMER" };

export function initialNewTicketState(customer?: Customer | null): NewTicketState {
  return customer ? { step: "details", customer } : { step: "identify", phone: "" };
}

export function newTicketTransition(state: NewTicketState, event: NewTicketEvent): NewTicketState {
  switch (event.type) {
    case "CUSTOMER_SELECTED":
      return state.step === "identify" ? { step: "details", customer: event.customer } : state;
    case "NOT_FOUND":
      return state.step === "identify" ? { step: "create-customer", phone: event.phone } : state;
    case "CUSTOMER_CREATED":
      return state.step === "create-customer" ? { step: "details", customer: event.customer } : state;
    case "CHANGE_CUSTOMER":
      return { step: "identify", phone: state.step === "details" ? "" : state.phone };
  }
}

/** Numéro de l'étape (1 à 2) pour l'indicateur de progression. */
export function stepNumber(state: NewTicketState): 1 | 2 {
  return state.step === "details" ? 2 : 1;
}

/** Destination d'un appelant reconnu : sa fiche, en « mode appel » (plaintes en cours en tête). */
export function knownCallerHref(customer: Pick<Customer, "id">): string {
  return `/clients/${customer.id}?appel=1`;
}
