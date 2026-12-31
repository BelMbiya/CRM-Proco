import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { authKeys } from "@/features/auth/api";
import type { Branding } from "@/lib/branding";

import { AppShell } from "./app-shell";

vi.mock("next/navigation", () => ({
  usePathname: () => "/",
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
}));
// Seul l'aiguillage chargement / erreur / application est testé ici.
vi.mock("./app-sidebar", () => ({ AppSidebar: () => null }));
vi.mock("./command-palette", () => ({ CommandPalette: () => null }));
vi.mock("./keyboard-shortcuts", () => ({ KeyboardShortcuts: () => null }));
vi.mock("./realtime-bridge", () => ({ RealtimeBridge: () => null }));
vi.mock("@/features/notifications/components/notification-bell", () => ({ NotificationBell: () => null }));
vi.mock("@/components/ui/sidebar", () => ({
  SidebarProvider: ({ children }: { children: React.ReactNode }) => children,
  SidebarInset: ({ children }: { children: React.ReactNode }) => children,
  SidebarTrigger: () => null,
}));

const user = {
  permissions: [],
  roles: [],
  must_change_password: false,
  two_factor: { required: false, enabled: false },
};

function json(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function setup() {
  const client = new QueryClient();
  render(
    <QueryClientProvider client={client}>
      <AppShell branding={{} as Branding} defaultSidebarOpen>
        <p>Contenu</p>
      </AppShell>
    </QueryClientProvider>,
  );
  return client;
}

describe("AppShell", () => {
  const fetchMock = vi.fn<typeof fetch>();

  beforeEach(() => {
    fetchMock.mockReset();
    vi.stubGlobal("fetch", fetchMock);
  });
  afterEach(() => vi.unstubAllGlobals());

  it("API injoignable : explique la panne au lieu d'un squelette infini, et permet de réessayer", async () => {
    fetchMock.mockRejectedValueOnce(new TypeError("Failed to fetch"));
    setup();

    expect(await screen.findByRole("alert")).toHaveTextContent(/impossible de joindre le serveur/i);
    expect(screen.queryByLabelText("Chargement")).not.toBeInTheDocument();

    fetchMock.mockResolvedValue(json(200, { data: user }));
    await userEvent.click(screen.getByRole("button", { name: "Réessayer" }));

    expect(await screen.findByText("Contenu")).toBeInTheDocument();
  });

  it.each([404, 500])("réponse %i : affiche l'erreur", async (status) => {
    fetchMock.mockResolvedValue(json(status, { title: "Ressource introuvable.", status }));
    setup();

    expect(await screen.findByRole("alert")).toHaveTextContent("Ressource introuvable.");
  });

  it("401 : reste sur le squelette, la redirection vers la connexion est en cours", async () => {
    fetchMock.mockResolvedValue(json(401, { title: "Non authentifié.", status: 401 }));
    const client = setup();

    await vi.waitFor(() => expect(client.getQueryState(authKeys.me)?.status).toBe("error"));

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
    expect(screen.getByLabelText("Chargement")).toBeInTheDocument();
  });

  it("⚡ coupure pendant une actualisation du profil : l'écran et ses saisies restent en place", async () => {
    fetchMock.mockResolvedValueOnce(json(200, { data: user }));
    const client = setup();
    await screen.findByText("Contenu");

    fetchMock.mockRejectedValue(new TypeError("Failed to fetch"));
    await act(async () => {
      await client.refetchQueries({ queryKey: authKeys.me });
      // TanStack Query notifie les composants au tour suivant : laisser le nouveau rendu se faire.
      await new Promise((resolve) => setTimeout(resolve, 20));
    });
    expect(client.getQueryState(authKeys.me)?.status).toBe("error");

    expect(screen.getByText("Contenu")).toBeInTheDocument();
  });
});
