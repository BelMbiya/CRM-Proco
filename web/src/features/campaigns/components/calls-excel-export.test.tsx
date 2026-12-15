import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const toastError = vi.fn();
const download = vi.fn(() => Promise.resolve());
let serverState: { id: string; status: string; row_count: number | null; error: string | null } = {
  id: "exp1",
  status: "pending",
  row_count: null,
  error: null,
};

vi.mock("sonner", () => ({ toast: { error: (...args: unknown[]) => toastError(...args), success: vi.fn() } }));
vi.mock("@/lib/api/download", () => ({ downloadFile: () => download() }));
vi.mock("../api", () => ({
  useRequestCampaignExport: () => ({
    isPending: false,
    mutate: (_filters: object, options: { onSuccess: (created: { id: string }) => void }) =>
      options.onSuccess({ id: "exp1" }),
  }),
  campaignExportQuery: () => ({
    queryKey: ["export", "exp1"],
    queryFn: () => ({ ...serverState }),
    refetchInterval: 20,
  }),
}));

import { CallsExcelExport } from "./calls-excel-export";

function renderExport() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <CallsExcelExport campaignId="c1" filters={{}} />
    </QueryClientProvider>,
  );
}

describe("CallsExcelExport", () => {
  beforeEach(() => {
    toastError.mockReset();
    download.mockClear();
    serverState = { id: "exp1", status: "pending", row_count: null, error: null };
  });

  it("distingue l'attente d'un worker de la préparation du fichier", async () => {
    renderExport();
    fireEvent.click(screen.getByRole("button", { name: /Tous les PV/ }));

    expect(await screen.findByRole("button", { name: /En file d'attente/ })).toBeDisabled();

    serverState = { ...serverState, status: "processing" };
    expect(await screen.findByRole("button", { name: /Préparation/ })).toBeDisabled();
  });

  it("rend la main et explique quoi faire quand le serveur met la demande en échec", async () => {
    renderExport();
    fireEvent.click(screen.getByRole("button", { name: /Tous les PV/ }));
    await screen.findByRole("button", { name: /En file d'attente/ });

    serverState = { ...serverState, status: "failed", error: "Le traitement en arrière-plan n'a pas démarré." };

    expect(await screen.findByRole("button", { name: /Tous les PV/ })).toBeEnabled();
    await waitFor(() => expect(toastError).toHaveBeenCalledWith("Le traitement en arrière-plan n'a pas démarré."));
    expect(download).not.toHaveBeenCalled();
  });

  it("télécharge le fichier une seule fois quand il est prêt", async () => {
    renderExport();
    fireEvent.click(screen.getByRole("button", { name: /Tous les PV/ }));
    await screen.findByRole("button", { name: /En file d'attente/ });

    serverState = { ...serverState, status: "ready", row_count: 3 };

    expect(await screen.findByRole("button", { name: /Tous les PV/ })).toBeEnabled();
    await new Promise((resolve) => setTimeout(resolve, 80));
    expect(download).toHaveBeenCalledTimes(1);
  });
});
