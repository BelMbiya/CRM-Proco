import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { CustomerDialPicker } from "./customer-dial-picker";

const search = vi.fn();
const mutate = vi.fn();

vi.mock("@/features/customers/api", () => ({
  customersQuery: ({ search: text }: { search: string }) => ({
    queryKey: ["customers", text],
    queryFn: () => search(text),
  }),
}));
vi.mock("../api", () => ({ useDialNumber: () => ({ mutate, isPending: false }) }));

const customer = {
  id: "cu1",
  name: "Grâce Tshala",
  name_pending: false,
  email: null,
  notes: null,
  preferred_language: null,
  created_at: null,
  updated_at: null,
  phones: [
    { number: "+243811111111", display: "081 111 1111", is_primary: false },
    { number: "+243822334455", display: "082 233 4455", is_primary: true },
  ],
};

const show = () => {
  const onOpened = vi.fn();
  const onTyping = vi.fn();
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <CustomerDialPicker campaignId="camp" onOpened={onOpened} onTyping={onTyping} />
    </QueryClientProvider>,
  );
  return { onOpened, onTyping, input: screen.getByLabelText("Appeler un client du CRM") };
};

const type = async (input: HTMLElement, value: string) => {
  fireEvent.change(input, { target: { value } });
  await act(async () => {
    await vi.advanceTimersByTimeAsync(350);
  });
};

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  search.mockReset().mockResolvedValue({ data: [customer], meta: {} });
  mutate.mockReset();
});
afterEach(() => vi.useRealTimers());

describe("appel direct d'un client du CRM (hors base)", () => {
  it("cherche après une pause de frappe, une seule requête, numéro principal en premier", async () => {
    const { input, onTyping } = show();
    fireEvent.change(input, { target: { value: "Gr" } });
    fireEvent.change(input, { target: { value: "Grâ" } });
    await type(input, "Grâce");

    expect(search).toHaveBeenCalledTimes(1);
    expect(search).toHaveBeenCalledWith("Grâce");
    expect(onTyping).toHaveBeenLastCalledWith(true);
    const buttons = await screen.findAllByRole("button", { name: /Appeler Grâce Tshala au/ });
    expect(buttons.map((button) => button.textContent)).toEqual(["082 233 4455", "081 111 1111"]);
  });

  it("un clic sur un numéro ouvre l'appel au numéro E.164 de la fiche", async () => {
    const { input } = show();
    await type(input, "Grâce");
    fireEvent.click(await screen.findByRole("button", { name: "Appeler Grâce Tshala au 082 233 4455" }));

    expect(mutate).toHaveBeenCalledWith({ phone: "+243822334455", name: null }, expect.anything());
  });

  it("🛡️ un numéro tapé n'est jamais envoyé en recherche (il serait dans l'URL)", async () => {
    const { input } = show();
    await type(input, "081 234 5678");

    expect(search).not.toHaveBeenCalled();
    expect(screen.getByRole("status")).toHaveTextContent("C'est un numéro");
  });

  it("refus du serveur (collègue en ligne avec ce numéro) : message affiché", async () => {
    mutate.mockImplementation((_body, { onError }) =>
      onError({ status: 409, detail: "Ce numéro est en ligne avec un collègue.", fieldErrors: {} }),
    );
    const { input } = show();
    await type(input, "Grâce");
    fireEvent.click(await screen.findByRole("button", { name: "Appeler Grâce Tshala au 082 233 4455" }));

    expect(await screen.findByText(/Impossible d'ouvrir|en ligne avec un collègue/)).toBeInTheDocument();
  });

  it("aucun résultat : le dit clairement", async () => {
    search.mockResolvedValue({ data: [], meta: {} });
    const { input } = show();
    await type(input, "Zzz");

    expect(await screen.findByText("Aucun client ne correspond à « Zzz ».")).toBeInTheDocument();
  });
});
