import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

type Team = { id: string; name: string };
type Agent = {
  id: string;
  name: string;
  username: string;
  team: Team | null;
  eligible: boolean;
  total: number;
  remaining: number;
  callbacks: number;
  done: number;
};

let bases: { unassigned: number; teams: (Team & { eligible: number })[]; agents: Agent[] };
const distribute = vi.fn();
const release = vi.fn();

vi.mock("sonner", () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock("../api", () => ({
  agentBasesQuery: () => ({ queryKey: ["bases"], queryFn: () => bases }),
  useDistribute: () => ({ mutateAsync: distribute, isPending: false }),
  useReleaseBase: () => ({ mutateAsync: release, isPending: false }),
}));

import { AgentBasesCard } from "./agent-bases-card";

const agent = (id: string, name: string, base: Partial<Agent> = {}): Agent => ({
  id,
  name,
  username: name.toLowerCase(),
  team: { id: "t1", name: "Service client" },
  eligible: true,
  total: 0,
  remaining: 0,
  callbacks: 0,
  done: 0,
  ...base,
});

const show = async (props: Partial<{ editable: boolean; active: boolean }> = {}) => {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <AgentBasesCard campaignId="c1" editable={props.editable ?? true} active={props.active ?? true} />
    </QueryClientProvider>,
  );
  await screen.findByText(/non attribué/);
};

describe("bases des agents (pilotage)", () => {
  beforeEach(() => {
    distribute.mockReset();
    release.mockReset().mockResolvedValue({ released: 4 });
    bases = {
      unassigned: 10,
      teams: [{ id: "t1", name: "Service client", eligible: 2 }],
      agents: [
        agent("a1", "Awa", { total: 6, remaining: 3, callbacks: 1, done: 2 }),
        agent("a2", "Bola"),
        agent("a3", "Ancien", { eligible: false }),
      ],
    };
  });

  it("affiche chaque base avec son avancement, sans les agents sans base", async () => {
    await show();
    const row = screen.getByRole("row", { name: /Awa/ });
    expect(within(row).getByText("33 %")).toBeInTheDocument();
    expect(screen.queryByRole("row", { name: /Bola/ })).not.toBeInTheDocument();
  });

  it("alerte quand la campagne est active et que personne n'a de numéro à appeler", async () => {
    bases.agents = [agent("a2", "Bola")];
    await show();
    expect(screen.getByText("Personne ne peut appeler")).toBeInTheDocument();
  });

  it("répartir : aperçu d'abord, puis confirmation du même plan", async () => {
    distribute
      .mockResolvedValueOnce({ applied: false, allocations: [{ agent_id: "a2", name: "Bola", count: 10 }] })
      .mockResolvedValueOnce({ applied: true, allocations: [{ agent_id: "a2", name: "Bola", count: 10 }] });
    await show();

    fireEvent.click(screen.getByRole("button", { name: /Répartir/ }));
    const dialog = await screen.findByRole("dialog");
    expect(within(dialog).queryByLabelText("Ancien")).not.toBeInTheDocument();
    fireEvent.click(within(dialog).getByLabelText(/Bola/));
    fireEvent.click(within(dialog).getByRole("button", { name: /Voir l'aperçu/ }));

    expect(await within(dialog).findByText("+10")).toBeInTheDocument();
    expect(distribute).toHaveBeenLastCalledWith({ agents: ["a2"], teams: [], mode: "equal", dry_run: true });

    fireEvent.click(within(dialog).getByRole("button", { name: /Confirmer la répartition/ }));
    await waitFor(() =>
      expect(distribute).toHaveBeenLastCalledWith({ agents: ["a2"], teams: [], mode: "equal", dry_run: false }),
    );
  });

  it("changer le mode efface l'aperçu : on ne confirme jamais un plan périmé", async () => {
    distribute.mockResolvedValue({ applied: false, allocations: [{ agent_id: "a2", name: "Bola", count: 10 }] });
    await show();

    fireEvent.click(screen.getByRole("button", { name: /Répartir/ }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(within(dialog).getByLabelText(/Bola/));
    fireEvent.click(within(dialog).getByRole("button", { name: /Voir l'aperçu/ }));
    await within(dialog).findByText("+10");

    fireEvent.click(within(dialog).getByRole("radio", { name: /Équilibrer/ }));
    expect(within(dialog).queryByText("+10")).not.toBeInTheDocument();
    expect(within(dialog).queryByRole("button", { name: /Confirmer/ })).not.toBeInTheDocument();
  });

  it("retirer une base demande confirmation, en annonçant les numéros libérés", async () => {
    await show();
    fireEvent.click(screen.getByRole("button", { name: "Retirer la base restante de Awa" }));
    const confirm = await screen.findByRole("alertdialog");
    expect(confirm).toHaveTextContent(/4 numéros non terminés/);

    fireEvent.click(within(confirm).getByRole("button", { name: "Retirer" }));
    await waitFor(() => expect(release).toHaveBeenCalledWith("a1"));
  });

  it("par équipe : tous ses membres éligibles deviennent destinataires, la requête n'envoie que l'équipe", async () => {
    bases.teams = [
      { id: "t1", name: "Service client", eligible: 2 },
      { id: "t2", name: "Recouvrement", eligible: 1 },
    ];
    bases.agents.push(agent("a5", "Kale", { team: { id: "t2", name: "Recouvrement" } }));
    distribute.mockResolvedValue({
      applied: false,
      allocations: [
        { agent_id: "a1", name: "Awa", count: 5 },
        { agent_id: "a2", name: "Bola", count: 5 },
      ],
    });
    await show();

    fireEvent.click(screen.getByRole("button", { name: /Répartir/ }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(within(dialog).getByLabelText(/Service client/));
    expect(within(dialog).getByText("2 destinataires")).toBeInTheDocument();

    // Côté agents : les membres de l'équipe sont cochés d'office, non décochables.
    fireEvent.click(within(dialog).getByRole("radio", { name: /Agents/ }));
    expect(within(dialog).getByLabelText(/Awa/)).toBeDisabled();
    fireEvent.click(within(dialog).getByLabelText(/Kale/));
    expect(within(dialog).getByText("3 destinataires")).toBeInTheDocument();

    fireEvent.click(within(dialog).getByRole("button", { name: /Voir l'aperçu/ }));
    await waitFor(() =>
      expect(distribute).toHaveBeenLastCalledWith({ teams: ["t1"], agents: ["a5"], mode: "equal", dry_run: true }),
    );
    expect(await within(dialog).findByRole("status")).toHaveTextContent("10 numéros pour 2 agents : 5 chacun.");
  });

  it("mille agents : recherche sans accents puis « Cocher les affichés » sur le seul résultat", async () => {
    bases.teams = [{ id: "t1", name: "Service client", eligible: 1000 }];
    bases.agents = Array.from({ length: 1000 }, (_, index) => agent(`x${index}`, `Agent ${index}`));
    bases.agents[421] = agent("x421", "Grâce Ilunga");
    await show();

    fireEvent.click(screen.getByRole("button", { name: /Répartir/ }));
    const dialog = await screen.findByRole("dialog");
    expect(within(dialog).getByText("1 000 agents éligibles")).toBeInTheDocument();
    // DOM léger : 100 lignes d'abord, le reste à la demande ou par la recherche.
    expect(within(dialog).getAllByRole("listitem")).toHaveLength(100);
    fireEvent.change(within(dialog).getByLabelText("Rechercher un agent"), { target: { value: "grace" } });

    // Rendu différé (useDeferredValue) de 1 000 lignes sous jsdom : délai d'attente explicite, car la
    // suite complète tourne en parallèle et le délai par défaut (1 s) devient aléatoire sous charge.
    await within(dialog).findByText("1 agent affiché", {}, { timeout: 5_000 });
    fireEvent.click(within(dialog).getByRole("button", { name: "Cocher l'agent affiché" }));
    expect(within(dialog).getByText("1 destinataire")).toBeInTheDocument();
  }, 20_000);

  it("campagne terminée : lecture seule", async () => {
    await show({ editable: false, active: false });
    expect(screen.queryByRole("button", { name: /Répartir/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Retirer/ })).not.toBeInTheDocument();
  });
});
