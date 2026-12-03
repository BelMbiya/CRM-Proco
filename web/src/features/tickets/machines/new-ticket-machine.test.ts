import { describe, expect, it } from "vitest";

import type { Customer } from "@/features/customers/model";

import { initialNewTicketState, knownCallerHref, newTicketTransition, stepNumber } from "./new-ticket-machine";

const customer: Customer = {
  id: "01jd4xq0b6n3v6e0m4n4y5tq2r",
  name: "Mamie Kabongo",
  name_pending: false,
  email: null,
  notes: null,
  preferred_language: null,
  phones: [{ number: "+243812345678", display: "+243 812 345 678", is_primary: true }],
  created_at: null,
  updated_at: null,
};

describe("parcours nouvel appel", () => {
  it("démarre sur l'identification, ou directement au détail si le client est connu", () => {
    expect(initialNewTicketState()).toEqual({ step: "identify", phone: "" });
    expect(initialNewTicketState(customer)).toEqual({ step: "details", customer });
  });

  it("appelant connu → sa fiche, en mode appel", () => {
    expect(knownCallerHref(customer)).toBe(`/clients/${customer.id}?appel=1`);
  });

  it("client choisi depuis sa fiche → détail du ticket", () => {
    const next = newTicketTransition({ step: "identify", phone: "" }, { type: "CUSTOMER_SELECTED", customer });

    expect(next).toEqual({ step: "details", customer });
    expect(stepNumber(next)).toBe(2);
  });

  it("numéro inconnu → création de la fiche avec le numéro pré-rempli, puis détail", () => {
    const creating = newTicketTransition({ step: "identify", phone: "" }, { type: "NOT_FOUND", phone: "0812345678" });
    expect(creating).toEqual({ step: "create-customer", phone: "0812345678" });

    expect(newTicketTransition(creating, { type: "CUSTOMER_CREATED", customer })).toEqual({
      step: "details",
      customer,
    });
  });

  it("changer de client revient à l'identification", () => {
    expect(newTicketTransition({ step: "details", customer }, { type: "CHANGE_CUSTOMER" })).toEqual({
      step: "identify",
      phone: "",
    });
    expect(newTicketTransition({ step: "create-customer", phone: "0812" }, { type: "CHANGE_CUSTOMER" })).toEqual({
      step: "identify",
      phone: "0812",
    });
  });

  it("🛡️ ignore un événement hors séquence (réponse réseau tardive)", () => {
    const details = { step: "details", customer } as const;

    expect(newTicketTransition(details, { type: "NOT_FOUND", phone: "0999" })).toBe(details);
    expect(newTicketTransition({ step: "identify", phone: "" }, { type: "CUSTOMER_CREATED", customer })).toEqual({
      step: "identify",
      phone: "",
    });
  });
});
