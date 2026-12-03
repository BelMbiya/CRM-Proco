import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const mutateAsync = vi.fn();

vi.mock("../api", () => ({ useCreateUser: () => ({ mutateAsync }) }));

import { CreateUserDialog } from "./create-user-dialog";

const actor = { roles: ["admin"], permissions: ["users.create"] } as never;
const TEMPORARY = "Kx7m-Pq2r-Ab3d-Ef4g";

async function create() {
  fireEvent.click(screen.getByRole("button", { name: "Créer un utilisateur" }));
  fireEvent.change(await screen.findByLabelText("Nom complet"), { target: { value: "Awa Diallo" } });
  fireEvent.change(screen.getByLabelText("Identifiant"), { target: { value: "awa.diallo" } });
  fireEvent.change(screen.getByLabelText("Adresse e-mail"), { target: { value: "awa@proco.test" } });
  fireEvent.click(screen.getByRole("button", { name: "Créer le compte" }));
}

describe("création d'un compte au mot de passe temporaire", () => {
  beforeEach(() => {
    mutateAsync.mockReset().mockResolvedValue({
      user: { name: "Awa Diallo", username: "awa.diallo" },
      temporary: { temporary_password: TEMPORARY, temporary_password_expires_at: "2026-12-06T10:00:00Z" },
    });
    render(<CreateUserDialog actor={actor} />);
  });

  it("aucun e-mail : le formulaire l'annonce", async () => {
    fireEvent.click(screen.getByRole("button", { name: "Créer un utilisateur" }));
    expect(await screen.findByText(/mot de passe temporaire est généré/)).toBeInTheDocument();
  });

  it("montre l'identifiant et le mot de passe temporaire une fois le compte créé", async () => {
    await create();

    expect(await screen.findByText(TEMPORARY)).toBeInTheDocument();
    expect(screen.getByText("awa.diallo")).toBeInTheDocument();
    expect(screen.getByText(/ne sera plus affiché/)).toBeInTheDocument();
    expect(mutateAsync).toHaveBeenCalledWith({
      name: "Awa Diallo",
      username: "awa.diallo",
      email: "awa@proco.test",
      role: "agent",
    });
  });

  it("🛡️ le mot de passe disparaît à la fermeture et n'est pas réaffiché à la réouverture", async () => {
    await create();
    fireEvent.click(await screen.findByRole("button", { name: "J'ai noté le mot de passe" }));
    await waitFor(() => expect(screen.queryByText(TEMPORARY)).not.toBeInTheDocument());

    fireEvent.click(screen.getByRole("button", { name: "Créer un utilisateur" }));
    expect(await screen.findByLabelText("Nom complet")).toBeInTheDocument();
    expect(screen.queryByText(TEMPORARY)).not.toBeInTheDocument();
  });
});
