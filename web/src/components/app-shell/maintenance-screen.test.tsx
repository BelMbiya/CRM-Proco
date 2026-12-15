import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";

import { ApiError } from "@/lib/api/errors";
import { maintenance } from "@/lib/api/maintenance";

import { MaintenanceScreen } from "./maintenance-screen";

const unavailable = () =>
  new ApiError({ status: 503, slug: "service-unavailable", title: "Service temporairement indisponible." });

function renderScreen() {
  const client = new QueryClient();
  const refetch = vi.spyOn(client, "refetchQueries").mockResolvedValue(undefined);
  render(
    <QueryClientProvider client={client}>
      <MaintenanceScreen />
    </QueryClientProvider>,
  );
  return refetch;
}

describe("écran de maintenance", () => {
  afterEach(() => {
    act(() => maintenance.recovered());
    vi.useRealTimers();
  });

  it("reste invisible tant que l'API répond", () => {
    renderScreen();

    expect(screen.queryByText("Maintenance en cours")).not.toBeInTheDocument();
  });

  it("apparaît sur une 503 de maintenance et disparaît à la première réponse réussie", () => {
    renderScreen();

    act(() => maintenance.report(unavailable()));
    expect(screen.getByRole("alertdialog", { name: "Maintenance en cours" })).toBeInTheDocument();

    act(() => maintenance.recovered());
    expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument();
  });

  it("ignore les autres erreurs (une 500 ou une 503 d'une autre nature restent des erreurs locales)", () => {
    renderScreen();

    act(() => {
      maintenance.report(new ApiError({ status: 500, slug: "server-error", title: "Erreur." }));
      maintenance.report(new ApiError({ status: 503, slug: "other", title: "Autre." }));
      maintenance.report(new Error("réseau"));
    });

    expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument();
  });

  it("réessaie seul toutes les 15 secondes, et à la demande", async () => {
    vi.useFakeTimers();
    const refetch = renderScreen();
    act(() => maintenance.report(unavailable()));

    act(() => vi.advanceTimersByTime(15_000));
    expect(refetch).toHaveBeenCalledTimes(1);
    expect(refetch).toHaveBeenCalledWith({ type: "active" });
    // Fin de la vérification en cours : le bouton redevient actif.
    await act(async () => {});

    fireEvent.click(screen.getByRole("button", { name: "Réessayer maintenant" }));
    expect(refetch).toHaveBeenCalledTimes(2);
  });
});
