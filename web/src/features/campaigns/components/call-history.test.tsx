import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const pdf = vi.fn();
const excel = vi.fn();
let customer: object | null = null;
let total = 1;
let requests: { cursor: string | null; perPage: number; filters: object }[] = [];

vi.mock("@/features/pv/actions", () => ({
  useCallPv: () => ({ mutate: pdf, isPending: false }),
  useCallPvExcel: () => ({ mutate: excel, isPending: false }),
}));
vi.mock("../api", () => ({
  CALLS_PAGE_SIZES: [10, 20, 50],
  campaignCallsQuery: (_id: string, filters: object, page: { cursor: string | null; perPage: number }) => ({
    queryKey: ["calls", filters, page],
    placeholderData: (previous: unknown) => previous,
    queryFn: () => {
      requests.push({ ...page, filters });
      const start = Number(page.cursor ?? 0);
      const count = Math.max(0, Math.min(page.perPage, total - start));
      return {
        data: Array.from({ length: count }, (_, index) => ({
          id: `call${start + index + 1}`,
          ended_at: "2026-12-01T10:00:00Z",
          duration_seconds: 30,
          outcome: { value: "refused", label: "Refus" },
          agent: { id: "a", name: "Awa" },
          contact: { id: "c", phone: "+243812345678", phone_display: `n° ${start + index + 1}`, name: null },
          customer,
          notes: null,
        })),
        meta: { total, next_cursor: start + count < total ? String(start + count) : null },
      };
    },
  }),
}));
vi.mock("./calls-excel-export", () => ({ CallsExcelExport: () => <button type="button">Tous les PV (Excel)</button> }));

import { CallHistory } from "./call-history";

const view = (props: Partial<React.ComponentProps<typeof CallHistory>> = {}) => (
  <CallHistory campaignId="k" title="Mes appels" showAgent={false} exportable {...props} />
);
const open = (props: Partial<React.ComponentProps<typeof CallHistory>> = {}) => {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const wrap = (node: React.ReactNode) => <QueryClientProvider client={client}>{node}</QueryClientProvider>;
  const result = render(wrap(view(props)));
  return { update: (next: Partial<React.ComponentProps<typeof CallHistory>>) => result.rerender(wrap(view(next))) };
};

describe("historique : PV de chaque appel", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    customer = null;
    total = 1;
    requests = [];
  });

  it("PDF et Excel, chacun pour son appel", async () => {
    open();
    fireEvent.click(await screen.findByRole("button", { name: "PV PDF de l'appel au n° 1" }));
    fireEvent.click(screen.getByRole("button", { name: "PV Excel de l'appel au n° 1" }));
    expect(pdf).toHaveBeenCalledWith("call1", expect.anything());
    expect(excel).toHaveBeenCalledWith("call1", expect.anything());
  });

  it("un nom provisoire n'est pas présenté comme une identité", async () => {
    customer = { id: "u", name: "Client +243 812 345 678", name_pending: true };
    open();
    await waitFor(() => expect(screen.getByText("Non identifié")).toBeInTheDocument());
  });
});

describe("historique : pagination", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    customer = null;
    total = 25;
    requests = [];
  });
  const go = (name: "Suivant" | "Précédent") => fireEvent.click(screen.getByRole("button", { name }));

  it("10 appels par page, avec le total, aller et retour", async () => {
    open();
    expect(await screen.findByText("n° 1")).toBeInTheDocument();
    expect(screen.getByText("1–10 sur 25")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Précédent" })).toBeDisabled();

    go("Suivant");
    expect(await screen.findByText("n° 11")).toBeInTheDocument();
    expect(screen.queryByText("n° 1")).not.toBeInTheDocument();
    go("Suivant");
    expect(await screen.findByText("21–25 sur 25")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Suivant" })).toBeDisabled();

    go("Précédent");
    expect(await screen.findByText("11–20 sur 25")).toBeInTheDocument();
  });

  it("changer de filtre revient à la première page", async () => {
    const { update } = open();
    await screen.findByText("n° 1");
    go("Suivant");
    await screen.findByText("n° 11");
    update({ filters: { outcome: "refused" } });
    expect(await screen.findByText("n° 1")).toBeInTheDocument();
    expect(requests.at(-1)).toEqual({ cursor: null, perPage: 10, filters: { outcome: "refused" } });
  });

  it("une seule page : pas de pagination inutile, mais le total", async () => {
    total = 8;
    open();
    expect(await screen.findByText("1–8 sur 8")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Suivant" })).not.toBeInTheDocument();
  });

  it("⚡ double clic sur Suivant : une seule page avancée", async () => {
    open();
    await screen.findByText("n° 1");
    go("Suivant");
    fireEvent.click(screen.getByRole("button", { name: "Suivant" }));
    expect(await screen.findByText("11–20 sur 25")).toBeInTheDocument();
  });

  it("l'export n'est proposé que s'il est permis et qu'il y a des appels", async () => {
    const { update } = open();
    expect(await screen.findByRole("button", { name: "Tous les PV (Excel)" })).toBeInTheDocument();
    update({ exportable: false });
    await waitFor(() => expect(screen.queryByRole("button", { name: "Tous les PV (Excel)" })).not.toBeInTheDocument());
  });
});
