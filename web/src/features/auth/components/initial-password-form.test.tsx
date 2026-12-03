import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError } from "@/lib/api/errors";

const replace = vi.fn();
const mutateAsync = vi.fn();

vi.mock("next/navigation", () => ({ useRouter: () => ({ replace }) }));
vi.mock("../api", () => ({
  meQuery: {
    queryKey: ["me"],
    queryFn: () => ({ username: "awa.diallo", name: "Awa Diallo", email: "awa.diallo@proco.test" }),
  },
  useSetInitialPassword: () => ({ mutateAsync, isPending: false }),
}));

import { InitialPasswordForm } from "./initial-password-form";

const TEMPORARY = "Kx7m-Pq2r-Ab3d-Ef4g";
const fill = (current: string, password: string, confirmation = password) => {
  fireEvent.change(screen.getByLabelText("Mot de passe temporaire"), { target: { value: current } });
  fireEvent.change(screen.getByLabelText("Nouveau mot de passe"), { target: { value: password } });
  fireEvent.change(screen.getByLabelText("Confirmation"), { target: { value: confirmation } });
  fireEvent.click(screen.getByRole("button", { name: "Enregistrer mon mot de passe" }));
};

describe("première connexion : choisir son mot de passe", () => {
  beforeEach(() => {
    replace.mockReset();
    mutateAsync.mockReset().mockResolvedValue(undefined);
    render(
      <QueryClientProvider client={new QueryClient()}>
        <InitialPasswordForm />
      </QueryClientProvider>,
    );
  });

  it("envoie le temporaire et le nouveau, puis ouvre le CRM", async () => {
    fill(TEMPORARY, "Une-Phrase-Tres-Solide-42");
    await waitFor(() => expect(replace).toHaveBeenCalledWith("/"));
    expect(mutateAsync).toHaveBeenCalledWith({
      current_password: TEMPORARY,
      password: "Une-Phrase-Tres-Solide-42",
      password_confirmation: "Une-Phrase-Tres-Solide-42",
    });
  });

  it("refuse sans appel à l'API un mot de passe faible, différent de sa confirmation ou identique au temporaire", () => {
    fill(TEMPORARY, "court");
    fill(TEMPORARY, "Une-Phrase-Tres-Solide-42", "autre");
    fill(TEMPORARY, TEMPORARY);
    fill("", "Une-Phrase-Tres-Solide-42");
    expect(mutateAsync).not.toHaveBeenCalled();
  });

  it("affiche le refus de l'API sur le bon champ", async () => {
    mutateAsync.mockRejectedValue(
      new ApiError({
        status: 422,
        slug: "validation",
        title: "Données invalides",
        fieldErrors: { current_password: ["Le mot de passe est incorrect."] },
      }),
    );
    fill("mauvais-temporaire", "Une-Phrase-Tres-Solide-42");
    expect(await screen.findByText("Le mot de passe est incorrect.")).toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });

  it("déjà changé (409) : retour au CRM", async () => {
    mutateAsync.mockRejectedValue(new ApiError({ status: 409, slug: "password-change-not-required", title: "x" }));
    fill(TEMPORARY, "Une-Phrase-Tres-Solide-42");
    await waitFor(() => expect(replace).toHaveBeenCalledWith("/"));
  });
});
