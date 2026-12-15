import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const nextCall = vi.fn();
const session = {
  contact: {
    id: "c1",
    phone: "+243822334455",
    phone_display: "+243 822 334 455",
    name: "Grâce Tshala",
    attempt: 1,
    max_attempts: 3,
    is_callback: false,
    last_outcome: null,
    reserved_until: null,
  },
  customer: null,
  questionnaire: {
    version_id: "v1",
    definition: {
      intro: null,
      closing: null,
      questions: [
        {
          key: "consent",
          type: "single_choice",
          label: "Accord ?",
          help: null,
          required: true,
          options: [{ key: "oui", label: "Oui", action: null }],
          min: null,
          max: null,
          visible_if: null,
        },
      ],
    },
  },
  variables: {
    client: { nom: null, telephone: "", langue: null },
    agent: { nom: "Awa", prenom: "Awa" },
    campagne: { nom: "RNPS", periode: null },
    commanditaire: null,
  },
};

vi.mock("next/navigation", () => ({ useRouter: () => ({ replace: vi.fn(), push: vi.fn() }) }));
vi.mock("@/features/pv/actions", () => ({ useCallPv: () => ({ mutate: vi.fn(), isPending: false }) }));
vi.mock("@/features/tickets/components/ticket-form", () => ({ TicketForm: () => null }));
vi.mock("@/features/customers/components/customer-form-dialog", () => ({ CustomerFormDialog: () => null }));
vi.mock("./call-history", () => ({ CallHistory: () => null }));
vi.mock("./dial-form", () => ({
  DialForm: ({ onOpened, onTyping }: { onOpened: (s: unknown) => void; onTyping: (typing: boolean) => void }) => (
    <>
      <input aria-label="Numéro" onChange={(event) => onTyping(event.target.value !== "")} />
      <button
        type="button"
        onClick={() => {
          onTyping(false);
          onOpened(session);
        }}
      >
        Appeler ce numéro
      </button>
    </>
  ),
}));
vi.mock("../api", async (original) => ({
  ...(await original<typeof import("../api")>()),
  campaignQuery: () => ({ queryKey: ["campaign"], queryFn: () => ({ name: "RNPS" }) }),
  callbacksQuery: () => ({ queryKey: ["callbacks"], queryFn: () => [] }),
  myBaseQuery: () => ({ queryKey: ["my-base"], queryFn: () => ({ total: 5, to_call: 3, callbacks: 1, done: 1 }) }),
  useNextCall: () => ({ mutateAsync: nextCall, isPending: false }),
  useFinishCall: () => ({
    mutateAsync: () => Promise.resolve({ contact: {}, call: { id: "a1" } }),
    isPending: false,
  }),
  useReleaseCall: () => ({ mutate: vi.fn(), isPending: false }),
}));

import { CallDesk } from "./call-desk";

const flush = () => act(async () => void (await vi.advanceTimersByTimeAsync(0)));
const wait = (ms: number) => act(async () => void (await vi.advanceTimersByTimeAsync(ms)));
const click = async (name: RegExp | string) => {
  fireEvent.click(screen.getByRole("button", { name }));
  await flush();
};
const endCall = async () => {
  fireEvent.click(screen.getByRole("radio", { name: /Pas de réponse/ }));
  await click(/Terminer l'appel/);
};

describe("poste d'appel : aucun appel ne part sans décision de l'agent", () => {
  beforeEach(async () => {
    vi.useFakeTimers();
    window.localStorage.clear();
    nextCall.mockReset().mockResolvedValue({ data: session });
  });
  afterEach(() => vi.useRealTimers());

  const open = async () => {
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <CallDesk campaignId="c" />
      </QueryClientProvider>,
    );
    await flush();
  };

  it("par défaut : après un appel, on reste sur l'accueil du poste", async () => {
    await open();
    await click(/Appel suivant/);
    await endCall();
    await wait(60_000);

    expect(nextCall).toHaveBeenCalledTimes(1);
    expect(screen.getByRole("button", { name: /Appeler ce numéro/ })).toBeInTheDocument();
  });

  it("l'ancienne préférence « on » enregistrée dans le navigateur ne réactive pas l'enchaînement", async () => {
    window.localStorage.setItem("crm:call-desk:chain", "on");
    await open();
    await click(/Appel suivant/);
    await endCall();
    await wait(60_000);

    expect(nextCall).toHaveBeenCalledTimes(1);
  });

  it("après un numéro saisi à la main : jamais d'enchaînement, même activé", async () => {
    await open();
    fireEvent.click(screen.getByRole("checkbox"));
    await click(/Appeler ce numéro/);
    await endCall();
    await wait(60_000);

    expect(nextCall).not.toHaveBeenCalled();
    await click(/Appeler ce numéro/); // on peut saisir autant de numéros que l'on veut
    expect(screen.getByRole("button", { name: /Terminer l'appel/ })).toBeInTheDocument();
  });

  it("enchaînement activé par l'agent : l'appel suivant part après la pause", async () => {
    await open();
    fireEvent.click(screen.getByRole("checkbox"));
    await click(/Appel suivant/);
    await endCall();
    expect(nextCall).toHaveBeenCalledTimes(1);
    await wait(6_000);

    expect(nextCall).toHaveBeenCalledTimes(2);
  });

  it.each([
    ["un clic ailleurs", () => fireEvent.pointerDown(document.body)],
    ["une touche", () => fireEvent.keyDown(document.body, { key: "a" })],
    ["« Rester ici »", () => fireEvent.click(screen.getByRole("button", { name: /Rester ici/ }))],
    [
      "un onglet masqué",
      () => {
        vi.spyOn(document, "hidden", "get").mockReturnValue(true);
        document.dispatchEvent(new Event("visibilitychange"));
        vi.restoreAllMocks();
        nextCall.mockResolvedValue({ data: session });
      },
    ],
  ])("pendant la pause, %s l'annule", async (_label, act) => {
    await open();
    fireEvent.click(screen.getByRole("checkbox"));
    await click(/Appel suivant/);
    await endCall();
    nextCall.mockClear();
    act();
    await flush();
    await wait(60_000);

    expect(nextCall).not.toHaveBeenCalled();
  });

  it("« Appel suivant » ne prend pas le focus : Entrée maintenue ne relance rien", async () => {
    await open();

    expect(screen.getByRole("button", { name: /Appel suivant/ })).not.toHaveFocus();
  });

  it("numéro saisi : « Appel suivant » est neutralisé, il ne peut pas ignorer ce numéro", async () => {
    await open();
    const numero = screen.getByLabelText("Numéro");
    fireEvent.change(numero, { target: { value: "0876777777" } });
    expect(screen.getByRole("button", { name: /Appel suivant/ })).toBeDisabled();
    fireEvent.change(numero, { target: { value: "" } });
    expect(screen.getByRole("button", { name: /Appel suivant/ })).toBeEnabled();
  });

  it("base terminée : l'écran le dit et renvoie vers le superviseur", async () => {
    nextCall.mockResolvedValue({ data: null, meta: { reason: "base_finished", next_due_at: null } });
    await open();
    await click(/Appel suivant/);
    expect(screen.getByRole("status")).toHaveTextContent(/Votre base est terminée.*superviseur/);
  });

  it("aucune base : l'agent sait qu'aucun numéro ne lui est attribué", async () => {
    nextCall.mockResolvedValue({ data: null, meta: { reason: "no_base", next_due_at: null } });
    await open();
    await click(/Appel suivant/);
    expect(screen.getByRole("status")).toHaveTextContent(/Aucun numéro ne vous est attribué/);
  });

  it("affiche les compteurs de la base de l'agent", async () => {
    await open();
    expect(screen.getByLabelText("Ma base")).toHaveTextContent(/3 à appeler · 1 rappel · 1 terminé/);
  });
});
