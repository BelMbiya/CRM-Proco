import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { SystemHealth } from "../model";

const replace = vi.fn();
let search = "";
let response: () => Promise<SystemHealth> = async () => healthy();

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace }),
  usePathname: () => "/administration/supervision",
  useSearchParams: () => new URLSearchParams(search),
}));
vi.mock("../api", () => ({
  systemHealthQuery: (range: string) => ({ queryKey: ["system", range], queryFn: () => response() }),
}));

import { SystemHealthPage } from "./system-health-page";

function healthy(overrides: Partial<SystemHealth> = {}): SystemHealth {
  const point = (t: string, requests: number) => ({
    t,
    requests,
    errors_4xx: 0,
    errors_5xx: 0,
    p50_ms: requests ? 50 : null,
    p95_ms: requests ? 250 : null,
    queue_depth: 0,
  });

  return {
    status: "ok",
    checked_at: new Date().toISOString(),
    checks: [
      {
        key: "database",
        label: "Base de données",
        status: "ok",
        summary: "Joignable (2 ms).",
        details: { latency_ms: 2 },
      },
      {
        key: "queues",
        label: "Files de traitement",
        status: "ok",
        summary: "0 traitement(s) en attente.",
        details: { depth: { high: 0, long: 0 }, failed_last_24h: 0 },
      },
      {
        key: "scheduler",
        label: "Planificateur",
        status: "ok",
        summary: "Actif.",
        details: { last_heartbeat: new Date().toISOString() },
      },
      {
        key: "backups",
        label: "Sauvegardes",
        status: "ok",
        summary: "Dernière sauvegarde il y a 3 h, restauration vérifiée.",
        details: {
          last_backup: { at: "2026-12-13T01:30:00Z", size_bytes: 5 * 1024 ** 2 },
          last_verify: { at: "2026-12-13T04:00:00Z", status: "succeeded" },
          offsite: true,
        },
      },
      { key: "disk", label: "Espace disque", status: "ok", summary: "120 Go libres.", details: { free_percent: 62.5 } },
      { key: "realtime", label: "Temps réel", status: "ok", summary: "Joignable.", details: {} },
    ],
    environment: { app_version: "1.4.0", php_version: "8.4", environment: "production" },
    series: {
      range: "24h",
      step_seconds: 300,
      points: [point("2026-12-13T10:00:00Z", 12), point("2026-12-13T10:05:00Z", 30)],
    },
    ...overrides,
  };
}

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <SystemHealthPage />
    </QueryClientProvider>,
  );
}

describe("SystemHealthPage", () => {
  beforeEach(() => {
    replace.mockReset();
    search = "";
    response = async () => healthy();
  });

  it("affiche l'état global et chaque composant, avec un libellé d'état (pas seulement une couleur)", async () => {
    renderPage();

    expect(await screen.findByText("Système opérationnel")).toBeInTheDocument();
    expect(screen.getByText("Tous les services fonctionnent normalement.", { exact: false })).toBeInTheDocument();
    for (const label of [
      "Base de données",
      "Files de traitement",
      "Planificateur",
      "Sauvegardes",
      "Espace disque",
      "Temps réel",
    ]) {
      expect(screen.getByText(label)).toBeInTheDocument();
    }
    expect(screen.getAllByText("Normal")).toHaveLength(6);
    expect(screen.getByText("5 Mo")).toBeInTheDocument();
    expect(screen.getByText("Version 1.4.0", { exact: false })).toBeInTheDocument();
  });

  it("met en avant un incident et le composant en cause", async () => {
    const base = healthy();
    response = async () => ({
      ...base,
      status: "critical",
      checks: base.checks.map((check) =>
        check.key === "queues"
          ? {
              ...check,
              status: "critical" as const,
              summary: "Des traitements attendent depuis 12 min : aucun worker ne traite la file « long ».",
            }
          : check,
      ),
    });

    renderPage();

    expect(await screen.findByText("Incident en cours")).toBeInTheDocument();
    expect(screen.getByText("1 incident en cours.", { exact: false })).toBeInTheDocument();
    const card = screen.getByText("Files de traitement").closest("[data-slot=card]") as HTMLElement;
    expect(within(card).getByText("Incident")).toBeInTheDocument();
    expect(within(card).getByText(/aucun worker/)).toBeInTheDocument();
  });

  it("change la plage des courbes dans l'URL (vue partageable)", async () => {
    renderPage();
    await screen.findByText("Système opérationnel");

    fireEvent.click(screen.getByRole("radio", { name: "7 jours" }));

    expect(replace).toHaveBeenCalledWith("/administration/supervision?plage=7j", { scroll: false });
  });

  it("explique l'indisponibilité au lieu d'un écran vide", async () => {
    response = async () => {
      throw new Error("panne");
    };

    renderPage();

    expect(await screen.findByText("État du système indisponible")).toBeInTheDocument();
  });

  it("indique l'absence de mesure plutôt qu'une courbe vide", async () => {
    const base = healthy();
    response = async () => ({
      ...base,
      series: {
        ...base.series,
        points: base.series.points.map((point) => ({ ...point, requests: 0, p50_ms: null, p95_ms: null })),
      },
    });

    renderPage();

    expect(await screen.findByText("Aucune requête mesurée sur la période.")).toBeInTheDocument();
  });
});
