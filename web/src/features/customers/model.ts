import type { components } from "@/lib/api/schema";

export type Customer = components["schemas"]["CustomerResource"];
export type CustomerPhone = components["schemas"]["CustomerPhoneResource"];

/**
 * Contrôle de surface d'un numéro saisi (mêmes caractères admis que l'API).
 * La validation réelle — plan de numérotation, pays — est faite par l'API (libphonenumber) :
 * le front évite seulement un aller-retour pour une saisie manifestement fausse.
 */
const PHONE_CHARACTERS = /^[0-9+()\s.-]{3,30}$/;

export function looksLikePhone(value: string): boolean {
  const trimmed = value.trim();

  return PHONE_CHARACTERS.test(trimmed) && trimmed.replace(/\D/g, "").length >= 8;
}

export function primaryPhone(customer: Pick<Customer, "phones">): CustomerPhone | undefined {
  return customer.phones?.find((phone) => phone.is_primary) ?? customer.phones?.[0];
}

export const MAX_PHONES = 5;
