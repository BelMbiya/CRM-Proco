import { fireEvent, render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import type { ReportQuestion } from "../question-stats";
import { QuestionResults } from "./question-results";

const questions: ReportQuestion[] = [
  {
    key: "consent",
    label: "Pouvez-vous nous accorder quelques minutes ?",
    type: "single_choice",
    answered: 11,
    options: [
      { key: "yes", label: "Oui", count: 4 },
      { key: "no", label: "Non", count: 6 },
      { key: "later", label: "Me rappeler", count: 1 },
    ],
    average: null,
    distribution: [],
  },
  {
    key: "score",
    label: "Sur 10, recommanderiez-vous nos services ?",
    type: "nps",
    answered: 4,
    options: [],
    average: 6.3,
    // 2 détracteurs (3, 6), 1 passif (7), 1 promoteur (9) → NPS −25
    distribution: [0, 0, 0, 1, 0, 0, 1, 1, 0, 1, 0].map((count, value) => ({ value, count })),
  },
  {
    key: "comment",
    label: "Un commentaire ?",
    type: "long_text",
    answered: 3,
    options: [],
    average: null,
    distribution: [],
  },
];

const show = () => render(<QuestionResults questions={questions} calls={11} />);

describe("réponses au questionnaire", () => {
  it("une ligne compacte par question, avec son résumé, sans tout afficher d'un coup", () => {
    show();
    expect(screen.getAllByRole("listitem")).toHaveLength(3);
    expect(screen.getByRole("button", { name: /minutes \? — Non · 55 %/ })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /NPS −25 · moyenne 6,3/ })).toBeInTheDocument();
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });

  it("question à choix : réponses classées, nombre et part des répondants", () => {
    show();
    fireEvent.click(screen.getByRole("button", { name: /minutes/ }));
    const dialog = screen.getByRole("dialog");

    expect(within(dialog).getByText("Question 1 sur 3")).toBeInTheDocument();
    expect(within(dialog).getByText(/11 réponses sur 11 appels \(100 %\)/)).toBeInTheDocument();
    const rows = within(dialog).getAllByRole("row").slice(1);
    expect(rows.map((row) => row.textContent)).toEqual(["1Non655 %", "2Oui436 %", "3Me rappeler19 %"]);
  });

  it("note sur 10 : score NPS, groupes nommés (pas seulement colorés), distribution 0 à 10", () => {
    show();
    fireEvent.click(screen.getByRole("button", { name: /recommanderiez/ }));
    const dialog = screen.getByRole("dialog");

    expect(within(dialog).getByText("Score NPS").nextSibling).toHaveTextContent("−25");
    expect(within(dialog).getByText("Détracteurs")).toBeInTheDocument();
    expect(within(dialog).getByText("2 réponses · 50 %")).toBeInTheDocument();
    expect(within(dialog).getByRole("img", { name: /Distribution des notes/ })).toBeInTheDocument();
    expect(within(dialog).getByText(/n'ont pas atteint cette question/)).toBeInTheDocument();
  });

  it("navigation : boutons et flèches du clavier, en boucle", () => {
    show();
    fireEvent.click(screen.getByRole("button", { name: /minutes/ }));
    fireEvent.click(within(screen.getByRole("dialog")).getByRole("button", { name: /Suivante/ }));
    expect(screen.getByRole("dialog")).toHaveTextContent("Question 2 sur 3");

    fireEvent.keyDown(screen.getByRole("dialog"), { key: "ArrowRight" });
    expect(screen.getByRole("dialog")).toHaveTextContent("3 réponses libres");

    fireEvent.keyDown(screen.getByRole("dialog"), { key: "ArrowRight" });
    expect(screen.getByRole("dialog")).toHaveTextContent("Question 1 sur 3");
  });
});
