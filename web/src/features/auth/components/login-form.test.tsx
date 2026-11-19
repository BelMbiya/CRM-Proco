import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError } from "@/lib/api/errors";

import { LoginForm } from "./login-form";

const router = { push: vi.fn(), replace: vi.fn() };
let searchParams = new URLSearchParams();
const mutateAsync = vi.fn();

vi.mock("next/navigation", () => ({
  useRouter: () => router,
  useSearchParams: () => searchParams,
}));

vi.mock("@/features/auth/api", () => ({
  useLogin: () => ({ mutateAsync, isPending: false }),
}));

function fill(user: ReturnType<typeof userEvent.setup>, login: string, password: string) {
  return Promise.all([]).then(async () => {
    await user.type(screen.getByLabelText("Identifiant"), login);
    await user.type(screen.getByLabelText("Mot de passe"), password);
    await user.click(screen.getByRole("button", { name: "Se connecter" }));
  });
}

describe("LoginForm", () => {
  beforeEach(() => {
    searchParams = new URLSearchParams();
    mutateAsync.mockReset();
    router.push.mockReset();
    router.replace.mockReset();
  });

  it("affiche des messages clairs si les champs sont vides", async () => {
    const user = userEvent.setup();
    render(<LoginForm />);

    await user.click(screen.getByRole("button", { name: "Se connecter" }));

    expect(await screen.findByText("Saisissez votre e-mail ou votre identifiant.")).toBeInTheDocument();
    expect(screen.getByText("Saisissez votre mot de passe.")).toBeInTheDocument();
    expect(mutateAsync).not.toHaveBeenCalled();
  });

  it("connecte puis renvoie vers la page demandée (chemin interne uniquement)", async () => {
    searchParams = new URLSearchParams({ redirect: "/utilisateurs?page=2" });
    mutateAsync.mockResolvedValueOnce({ twoFactorRequired: false });
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "  a.diallo ", "Correct-Horse-Battery-9");

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith("/utilisateurs?page=2"));
    expect(mutateAsync).toHaveBeenCalledWith({ login: "a.diallo", password: "Correct-Horse-Battery-9" });
  });

  it("🛡️ ignore une redirection externe", async () => {
    searchParams = new URLSearchParams({ redirect: "https://evil.example" });
    mutateAsync.mockResolvedValueOnce({ twoFactorRequired: false });
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "a.diallo", "x");

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith("/"));
  });

  it("enchaîne sur la vérification en deux étapes si elle est requise", async () => {
    searchParams = new URLSearchParams({ redirect: "/audit" });
    mutateAsync.mockResolvedValueOnce({ twoFactorRequired: true });
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "admin.proco", "x");

    await waitFor(() => expect(router.push).toHaveBeenCalledWith("/connexion/verification?redirect=%2Faudit"));
  });

  it("affiche l'erreur de l'API sous le champ identifiant et vide le mot de passe", async () => {
    mutateAsync.mockRejectedValueOnce(
      new ApiError({
        status: 422,
        slug: "validation",
        title: "x",
        fieldErrors: { login: ["Identifiants incorrects."] },
      }),
    );
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "a.diallo", "mauvais");

    expect(await screen.findByText("Identifiants incorrects.")).toBeInTheDocument();
    expect(screen.getByLabelText("Mot de passe")).toHaveValue("");
    expect(screen.getByLabelText("Identifiant")).toHaveAttribute("aria-invalid", "true");
  });

  it("indique le délai d'attente après trop de tentatives", async () => {
    mutateAsync.mockRejectedValueOnce(
      new ApiError({ status: 429, slug: "too-many-requests", title: "Trop de tentatives.", retryAfterSeconds: 42 }),
    );
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "a.diallo", "x");

    expect(await screen.findByRole("alert")).toHaveTextContent("Réessayez dans 42 secondes");
  });

  it("signale une coupure réseau", async () => {
    mutateAsync.mockRejectedValueOnce(ApiError.network());
    const user = userEvent.setup();
    render(<LoginForm />);

    await fill(user, "a.diallo", "x");

    expect(await screen.findByRole("alert")).toHaveTextContent("Impossible de joindre le serveur");
  });

  it("permet d'afficher le mot de passe saisi", async () => {
    const user = userEvent.setup();
    render(<LoginForm />);
    const password = screen.getByLabelText("Mot de passe");

    expect(password).toHaveAttribute("type", "password");
    await user.click(screen.getByRole("button", { name: "Afficher le mot de passe" }));
    expect(password).toHaveAttribute("type", "text");
  });
});
