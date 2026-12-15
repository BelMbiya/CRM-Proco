import { render } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { TimeSeriesChart } from "./time-series-chart";

const at = (minutes: number) => new Date(Date.UTC(2026, 11, 13, 10, minutes)).toISOString();
const integer = (value: number) => String(Math.round(value));
const ms = (value: number) => `${Math.round(value)} ms`;

function axisLabels(container: HTMLElement): string[] {
  return Array.from(container.querySelectorAll("svg text[text-anchor='end']")).map((node) => node.textContent ?? "");
}

describe("TimeSeriesChart", () => {
  it("n'affiche jamais de graduation en double pour un comptage (0 / 1 / 1)", () => {
    const { container } = render(
      <TimeSeriesChart
        points={[
          { t: at(0), errors: 0 },
          { t: at(5), errors: 1 },
        ]}
        series={[{ key: "errors", label: "Erreurs", format: integer, integer: true }]}
        label="Erreurs"
      />,
    );

    const labels = axisLabels(container);
    expect(new Set(labels).size).toBe(labels.length);
    expect(labels).toEqual(["0", "1"]);
  });

  it("dessine un point isolé (entouré de valeurs absentes) au lieu de le perdre", () => {
    const { container } = render(
      <TimeSeriesChart
        points={[
          { t: at(0), p50: null },
          { t: at(5), p50: 40 },
          { t: at(10), p50: null },
        ]}
        series={[{ key: "p50", label: "p50", format: ms }]}
        label="Latence"
      />,
    );

    expect(container.querySelectorAll("circle")).toHaveLength(1);
  });

  it("trace la ligne d'objectif, visible même si les mesures restent en dessous", () => {
    const { container, getByText } = render(
      <TimeSeriesChart
        points={[
          { t: at(0), p95: 30 },
          { t: at(5), p95: 45 },
        ]}
        series={[{ key: "p95", label: "p95", format: ms }]}
        label="Latence"
        reference={{ value: 200, label: "Objectif p95 : 200 ms" }}
      />,
    );

    expect(getByText("Objectif p95 : 200 ms")).toBeInTheDocument();
    expect(container.querySelector("line[stroke-dasharray]")).not.toBeNull();
    expect(
      axisLabels(container)
        .filter((text) => !text.startsWith("Objectif"))
        .at(-1),
    ).toBe("200 ms");
  });
});
