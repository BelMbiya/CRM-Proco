import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";

import { writeDraft } from "@/lib/drafts";

import { CommentComposer } from "./comment-composer";

function renderComposer(ticketId = "01JTICKET") {
  return render(
    <QueryClientProvider client={new QueryClient()}>
      <CommentComposer ticketId={ticketId} />
    </QueryClientProvider>,
  );
}

afterEach(() => localStorage.clear());

describe("CommentComposer — brouillon et raccourci", () => {
  it("restaure le texte ET le type : une note interne reste une note interne", () => {
    writeDraft("comment:01JTICKET", JSON.stringify({ body: "Client rappelé, en attente", internal: true }));
    renderComposer();

    expect(screen.getByRole("textbox", { name: "Note interne" })).toHaveValue("Client rappelé, en attente");
    expect(screen.getByRole("radio", { name: "Note interne" })).toHaveAttribute("aria-checked", "true");
    expect(screen.getByText("Brouillon restauré.")).toBeInTheDocument();
  });

  it("🛡️ un brouillon falsifié est ignoré (pas d'injection de type ni de contenu)", () => {
    writeDraft("comment:01JTICKET", JSON.stringify({ body: 42, internal: "oui" }));
    renderComposer();

    expect(screen.getByRole("textbox", { name: "Échange client" })).toHaveValue("");
    expect(screen.queryByText("Brouillon restauré.")).not.toBeInTheDocument();
  });

  it("le brouillon d'un ticket n'apparaît pas sur un autre ticket", () => {
    writeDraft("comment:01JAUTRE", JSON.stringify({ body: "Pour un autre client", internal: false }));
    renderComposer();

    expect(screen.getByRole("textbox", { name: "Échange client" })).toHaveValue("");
  });

  it("R place le curseur dans la zone de saisie sans écrire la lettre", () => {
    renderComposer();
    const textarea = screen.getByRole("textbox", { name: "Échange client" });

    const event = new KeyboardEvent("keydown", { key: "r", bubbles: true, cancelable: true });
    fireEvent(document.body, event);

    expect(textarea).toHaveFocus();
    expect(event.defaultPrevented).toBe(true);
    expect(textarea).toHaveValue("");
  });

  it("« Effacer » supprime le brouillon restauré", () => {
    writeDraft("comment:01JTICKET", JSON.stringify({ body: "Ancien texte", internal: false }));
    renderComposer();

    fireEvent.click(screen.getByRole("button", { name: "Effacer" }));

    expect(screen.getByRole("textbox", { name: "Échange client" })).toHaveValue("");
    expect(localStorage.getItem("crm:draft:comment:01JTICKET")).toBeNull();
  });
});

describe("compte rendu d'échange : aucun envoi au client", () => {
  it("le libellé, le bouton et l'aide le disent", () => {
    renderComposer();
    expect(screen.getByRole("radio", { name: "Échange client" })).toBeChecked();
    expect(screen.getByRole("button", { name: "Enregistrer" })).toBeInTheDocument();
    expect(screen.getByText(/Rien n'est envoyé au client/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Envoyer" })).not.toBeInTheDocument();
  });
});
