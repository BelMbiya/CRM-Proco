import { fireEvent, render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { ChartDataDialog, type DataColumn, type DataRow } from "./chart-data-dialog";

const columns: DataColumn[] = [
  { key: "p50", label: "Médiane (p50)", format: (value) => `${Math.round(value)} ms` },
  { key: "p95", label: "p95", format: (value) => `${Math.round(value)} ms` },
];
const rows: DataRow[] = [
  { id: "1", period: "lundi 08:00", values: { p50: null, p95: null } },
  { id: "2", period: "lundi 08:05", values: { p50: 120, p95: 180 } },
  { id: "3", period: "lundi 08:10", values: { p50: 140, p95: 420 } },
];

const open = () => {
  render(
    <ChartDataDialog
      title="Temps de réponse"
      explanation="p95 : 95 % des requêtes répondent plus vite."
      periodLabel="Période"
      columns={columns}
      rows={rows}
      reference={{ key: "p95", value: 200, label: "Objectif p95 : 200 ms" }}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: /Données détaillées/ }));
  return screen.getByRole("dialog");
};

describe("données détaillées d'un graphique", () => {
  it("explique l'indicateur et résume chaque série : moyenne, pic et quand", () => {
    const dialog = open();
    expect(dialog).toHaveTextContent("p95 : 95 % des requêtes répondent plus vite.");
    const p95 = within(dialog).getByRole("region", { name: "p95" });
    expect(p95).toHaveTextContent("Moyenne par tranche300 ms");
    expect(p95).toHaveTextContent("Pic420 ms · lundi 08:10");
    expect(p95).toHaveTextContent(
      "1 tranche au-dessus de l'objectif (objectif p95 : 200 ms), soit 50 % des tranches mesurées.",
    );
  });

  it("masque les tranches vides par défaut, signale le pic et le dépassement en toutes lettres", () => {
    const dialog = open();
    const table = within(dialog).getByRole("table");
    expect(within(table).getAllByRole("row")).toHaveLength(3); // en-tête + 2 tranches mesurées
    expect(within(table).getByText("au-dessus de l'objectif")).toBeInTheDocument();

    fireEvent.click(within(dialog).getByLabelText(/Masquer les tranches sans activité \(1\)/));
    expect(within(table).getAllByRole("row")).toHaveLength(4);
  });

  it("tri par en-tête : plus récentes d'abord, puis par valeur", () => {
    const dialog = open();
    const periods = () =>
      within(within(dialog).getByRole("table"))
        .getAllByRole("rowheader")
        .map((cell) => cell.textContent);
    expect(periods()).toEqual(["lundi 08:10", "lundi 08:05"]);

    fireEvent.click(within(dialog).getByRole("button", { name: /^Période/ }));
    expect(periods()).toEqual(["lundi 08:05", "lundi 08:10"]);
  });
});
