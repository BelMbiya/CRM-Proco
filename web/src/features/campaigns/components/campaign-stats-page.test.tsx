import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const replace = vi.fn();
let permissions: string[] = [];
let stats: unknown;
let search = "";
let requested: { agent: string | null }[] = [];

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace }),
  usePathname: () => "/campagnes/statistiques",
  useSearchParams: () => new URLSearchParams(search),
}));
vi.mock("@/features/auth/api", () => ({
  meQuery: { queryKey: ["me"], queryFn: () => ({ id: "u1", name: "Moi", permissions }) },
}));
vi.mock("@/features/tickets/api", () => ({ teamsQuery: { queryKey: ["teams"], queryFn: () => [] } }));
vi.mock("../api", () => ({
  campaignsQuery: () => ({ queryKey: ["campaigns"], queryFn: () => [] }),
  campaignStatsQuery: (filters: { agent: string | null }) => ({
    queryKey: ["stats", filters],
    queryFn: () => {
      requested.push(filters);
      return stats;
    },
  }),
}));
const excel = vi.fn();
const pdf = vi.fn();
vi.mock("../stats-export", () => ({
  useStatsExcel: () => ({ mutate: excel, isPending: false }),
  useStatsPdf: () => ({ mutate: pdf, isPending: false }),
}));
vi.mock("@/components/charts/daily-bars-chart", () => ({ DailyBarsChart: () => null }));

import { CampaignStatsPage } from "./campaign-stats-page";

const CAMPAIGN = "01m869xvtsebh2pzg9fs6q3466";
const AGENT = "01m869xvtsebh2pzg9fs6q3467";
const counts = {
  calls: 4,
  reached: 3,
  completed: 1,
  refused: 2,
  callbacks: 0,
  unreached: 1,
  talk_seconds: 240,
  average_duration_seconds: 60,
};
const none = Object.fromEntries(Object.keys(counts).map((key) => [key, 0])) as typeof counts;
const campaign = (contacts: unknown) => ({
  id: CAMPAIGN,
  name: "RNPS",
  status: { value: "active", label: "Active" },
  ...counts,
  agents: 1,
  contacts,
});
const data = (over: object = {}) => ({
  period: { from: "2026-11-25", to: "2026-12-01" },
  totals: { ...counts, agents: 1, campaigns: 1 },
  outcomes: { completed: 1, refused: 2, no_answer: 1 },
  daily: [],
  campaigns: [campaign({ total: 10, done: 5 })],
  agents: [{ id: AGENT, name: "Awa Diallo", team: null, ...counts, campaigns: 1 }],
  ...over,
});
const open = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <CampaignStatsPage />
    </QueryClientProvider>,
  );

describe("statistiques des campagnes", () => {
  beforeEach(() => {
    replace.mockReset();
    search = "";
    requested = [];
    permissions = ["campaigns.view", "campaigns.manage"];
    stats = data();
  });

  it("pilotage : par campagne avec l'avancement, et par agent", async () => {
    open();
    const campaigns = await screen.findByRole("region", { name: "Par campagne" });
    expect(within(campaigns).getByText("(5/10)")).toBeInTheDocument();
    expect(within(campaigns).getByText("25 %")).toBeInTheDocument();
    expect(within(campaigns).getByRole("link", { name: "Résultats détaillés" })).toHaveAttribute(
      "href",
      `/campagnes/${CAMPAIGN}`,
    );
    const agents = await screen.findByRole("region", { name: "Par agent" });
    expect(within(agents).getByText("Sans équipe")).toBeInTheDocument();
  });

  it("un clic sur une campagne ou un agent filtre la page", async () => {
    open();
    fireEvent.click(await screen.findByRole("button", { name: "RNPS" }));
    expect(replace).toHaveBeenLastCalledWith(`/campagnes/statistiques?campagne=${CAMPAIGN}`, { scroll: false });
    fireEvent.click(await screen.findByRole("button", { name: "Awa Diallo" }));
    expect(replace).toHaveBeenLastCalledWith(`/campagnes/statistiques?agent=${AGENT}`, { scroll: false });
  });

  it("agent : ses chiffres seulement, ni tableau par agent, ni lien de pilotage, ni avancement", async () => {
    permissions = ["campaigns.view"];
    stats = data({ campaigns: [campaign(null)] });
    open();
    expect(await screen.findByRole("heading", { name: "Mes statistiques d'appels" })).toBeInTheDocument();
    expect(await screen.findByRole("region", { name: "Par campagne" })).toBeInTheDocument();
    expect(screen.queryByRole("region", { name: "Par agent" })).not.toBeInTheDocument();
    expect(screen.queryByRole("link", { name: "Résultats détaillés" })).not.toBeInTheDocument();
    expect(screen.queryByText("Liste traitée")).not.toBeInTheDocument();
  });

  it("sans appel : l'écran le dit, sans taux trompeur", async () => {
    stats = data({ totals: { ...none, agents: 0, campaigns: 0 }, campaigns: [], agents: [] });
    open();
    expect(await screen.findByText("Aucun appel")).toBeInTheDocument();
    expect(screen.queryByText(/^0 %/)).not.toBeInTheDocument();
  });

  it("le tri est annoncé (aria-sort) et s'inverse", async () => {
    open();
    const agents = await screen.findByRole("region", { name: "Par agent" });
    const header = within(agents).getByRole("columnheader", { name: "Appels" });
    expect(header).toHaveAttribute("aria-sort", "descending");
    fireEvent.click(within(header).getByRole("button"));
    expect(header).toHaveAttribute("aria-sort", "ascending");
  });

  describe("filtre par agent et recherche", () => {
    const find = async (text: string) =>
      fireEvent.change(await screen.findByRole("searchbox", { name: "Rechercher un agent ou une campagne" }), {
        target: { value: text },
      });

    beforeEach(() => {
      stats = data({
        campaigns: [campaign(null), { ...campaign(null), id: "c2", name: "Enquête qualité" }],
        agents: [
          { id: AGENT, name: "Awa Diallo", team: null, ...counts, campaigns: 1 },
          { id: "a2", name: "Élise Kabongo", team: { id: "t", name: "Nord" }, ...counts, campaigns: 1 },
        ],
      });
    });

    it("propose les agents de la période, même quand l'un d'eux est déjà choisi", async () => {
      search = `agent=${AGENT}`;
      open();
      await waitFor(() => expect(screen.getByRole("combobox", { name: "Agent" })).toHaveTextContent("Awa Diallo"));
      // La liste des choix vient des mêmes filtres SANS l'agent.
      expect(requested.map((filters) => filters.agent).sort()).toEqual([AGENT, null].sort());
    });

    it("un agent choisi sans appel sur la période reste affiché et peut être retiré", async () => {
      search = `agent=${CAMPAIGN}`;
      open();
      await waitFor(() =>
        expect(screen.getByRole("combobox", { name: "Agent" })).toHaveTextContent("Agent sélectionné"),
      );
      fireEvent.click(screen.getByRole("button", { name: "Réinitialiser" }));
      expect(replace).toHaveBeenLastCalledWith("/campagnes/statistiques", { scroll: false });
    });

    it("la recherche réduit les tableaux, sans accent ni casse, et par équipe", async () => {
      open();
      await find("elise");
      expect(screen.getByRole("button", { name: "Élise Kabongo" })).toBeInTheDocument();
      expect(screen.queryByRole("button", { name: "Awa Diallo" })).not.toBeInTheDocument();
      expect(screen.queryByRole("region", { name: "Par campagne" })).not.toBeInTheDocument();
      await find("nord");
      expect(screen.getByRole("button", { name: "Élise Kabongo" })).toBeInTheDocument();
      await find("rnps");
      expect(screen.getByRole("button", { name: "RNPS" })).toBeInTheDocument();
      expect(screen.queryByRole("button", { name: "Enquête qualité" })).not.toBeInTheDocument();
      expect(screen.queryByRole("region", { name: "Par agent" })).not.toBeInTheDocument();
    });

    it("recherche sans résultat : l'écran le dit et permet d'effacer", async () => {
      open();
      await find("zzz");
      expect(screen.getByText(/Aucun résultat pour « zzz »/)).toBeInTheDocument();
      fireEvent.click(screen.getByRole("button", { name: "Effacer la recherche" }));
      expect(screen.getByRole("button", { name: "Awa Diallo" })).toBeInTheDocument();
    });

    it("🛡️ le texte cherché (un nom) ne va jamais dans l'URL ni au serveur", async () => {
      open();
      await find("Awa");
      expect(replace).not.toHaveBeenCalled();
      expect(JSON.stringify(requested)).not.toContain("Awa");
    });

    it("🛡️ un agent n'a pas de filtre par agent", async () => {
      permissions = ["campaigns.view"];
      open();
      await screen.findByRole("region", { name: "Par campagne" });
      expect(screen.queryByRole("combobox", { name: "Agent" })).not.toBeInTheDocument();
    });
  });

  describe("export", () => {
    const menu = async (item: string) => {
      const trigger = await screen.findByRole("button", { name: "Exporter" });
      await waitFor(() => expect(trigger).toBeEnabled());
      fireEvent.keyDown(trigger, { key: "Enter" });
      fireEvent.click(await screen.findByRole("menuitem", { name: item }));
    };

    beforeEach(() => {
      excel.mockReset();
      pdf.mockReset();
      permissions = ["campaigns.view", "campaigns.manage", "campaigns.export"];
    });

    it("Excel : avec les filtres de la page", async () => {
      search = `campagne=${CAMPAIGN}`;
      open();
      await menu("Excel (.xlsx)");
      expect(excel).toHaveBeenCalledWith(expect.objectContaining({ campaign: CAMPAIGN }), expect.anything());
    });

    it("PDF : avec les filtres en clair", async () => {
      search = `campagne=${CAMPAIGN}&agent=${AGENT}`;
      open();
      await screen.findByRole("region", { name: "Par agent" });
      await menu("PDF");
      expect(pdf.mock.calls[0]?.[0].scope).toEqual({
        campaign: "RNPS",
        team: null,
        agent: "Awa Diallo",
        steering: true,
      });
    });

    it("agent : peut exporter ses propres chiffres", async () => {
      permissions = ["campaigns.view"];
      open();
      await menu("PDF");
      expect(pdf.mock.calls[0]?.[0].scope).toEqual({ campaign: null, team: null, agent: "Moi", steering: false });
    });

    it("🛡️ pilotage sans droit d'export : pas de bouton", async () => {
      permissions = ["campaigns.view", "campaigns.manage"];
      open();
      await screen.findByRole("region", { name: "Par campagne" });
      expect(screen.queryByRole("button", { name: "Exporter" })).not.toBeInTheDocument();
    });

    it("sans appel : rien à exporter", async () => {
      stats = data({ totals: { ...none, agents: 0, campaigns: 0 }, campaigns: [], agents: [] });
      open();
      await screen.findByText("Aucun appel");
      expect(screen.getByRole("button", { name: "Exporter" })).toBeDisabled();
    });
  });
});
