import { act, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError } from "@/lib/api/errors";

const dial = vi.fn();
const lookup = vi.fn();
let found: unknown = null;

vi.mock("@/components/brand/branding-context", () => ({ useCustomerLanguages: () => [] }));
vi.mock("@/features/customers/api", () => ({
  useLookupCustomer: () => ({ mutate: lookup, data: found }),
}));
vi.mock("../api", () => ({ useDialNumber: () => ({ mutate: dial, isPending: false }) }));

import { DialForm } from "./dial-form";

const invalid = new ApiError({
  status: 422,
  slug: "validation",
  title: "Données invalides",
  fieldErrors: { phone: ["Numéro de téléphone invalide."] },
});
const type = (value: string) => fireEvent.change(screen.getByLabelText("Numéro"), { target: { value } });

describe("saisie d'un numéro au poste d'appel", () => {
  const onTyping = vi.fn();
  beforeEach(() => {
    vi.useFakeTimers();
    vi.clearAllMocks();
    found = null;
    render(<DialForm campaignId="c" onOpened={vi.fn()} onTyping={onTyping} />);
  });
  afterEach(() => vi.useRealTimers());

  it("prévient le poste qu'un numéro est saisi, puis effacé", () => {
    type("0876");
    expect(onTyping).toHaveBeenLastCalledWith(true);
    fireEvent.click(screen.getByRole("button", { name: "Effacer" }));
    expect(onTyping).toHaveBeenLastCalledWith(false);
    expect(screen.getByLabelText("Numéro")).toHaveValue("");
  });

  it("« Appeler ce numéro » ouvre le numéro saisi", () => {
    type("0876777777");
    fireEvent.click(screen.getByRole("button", { name: "Appeler ce numéro" }));
    expect(dial).toHaveBeenCalledWith({ phone: "0876777777", name: null }, expect.anything());
  });

  it("un numéro impossible est signalé pendant la saisie, et la correction efface le message", () => {
    lookup.mockImplementation((_phone, options) => options.onError(invalid));
    type("87677777777");
    act(() => void vi.advanceTimersByTime(500));
    expect(screen.getByRole("status")).toHaveTextContent(/n'existe pas/);
    type("0876777777");
    expect(screen.queryByRole("status")).not.toBeInTheDocument();
  });

  it("une coupure réseau pendant la recherche n'accuse pas le numéro", () => {
    lookup.mockImplementation((_phone, options) => options.onError(ApiError.network()));
    type("0876777777");
    act(() => void vi.advanceTimersByTime(500));
    expect(screen.queryByRole("status")).not.toBeInTheDocument();
  });

  it("un refus du serveur est affiché", () => {
    dial.mockImplementation((_body, options) => options.onError(invalid));
    type("87677777777");
    fireEvent.click(screen.getByRole("button", { name: "Appeler ce numéro" }));
    act(() => {});
    expect(screen.getByRole("alert")).toHaveTextContent("Numéro de téléphone invalide.");
    type("0876777777");
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  describe("numéro déjà enregistré", () => {
    const recognise = (customer: object) => {
      found = customer;
      lookup.mockImplementation((_phone, options) => options.onSuccess());
      type("0876777777");
      act(() => void vi.advanceTimersByTime(500));
    };

    it("client nommé : identité reprise, pas de champ nom", () => {
      recognise({ name: "Kale Mbuyi", name_pending: false, preferred_language: null });
      expect(screen.getByRole("status")).toHaveTextContent("Kale Mbuyi");
      expect(screen.queryByLabelText(/Nom/)).not.toBeInTheDocument();
    });

    it("fiche sans nom : on peut le saisir, et il est envoyé", () => {
      recognise({ name: "Client +243 876 777 777", name_pending: true, preferred_language: null });
      expect(screen.getByText(/déjà enregistré, sans nom/)).toBeInTheDocument();
      fireEvent.change(screen.getByLabelText(/Nom/), { target: { value: "Kale Mbuyi" } });
      fireEvent.click(screen.getByRole("button", { name: "Appeler ce numéro" }));
      expect(dial).toHaveBeenCalledWith({ phone: "0876777777", name: "Kale Mbuyi" }, expect.anything());
    });
  });
});
