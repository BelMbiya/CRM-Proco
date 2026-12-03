import { describe, expect, it } from "vitest";

import { type Sla, type SlaClock, describeClock, relevantClock } from "./sla";

const now = new Date("2026-11-18T10:00:00Z");
const clock = (state: SlaClock["state"], due = "2026-11-18T12:00:00Z"): SlaClock => ({ due_at: due, state });

describe("SLA", () => {
  it("décrit chaque état avec un ton cohérent", () => {
    expect(describeClock(clock("ok"), now)).toMatchObject({
      tone: "ok",
      label: expect.stringMatching(/^Échéance dans/),
    });
    expect(describeClock(clock("warning"), now).tone).toBe("warning");
    expect(describeClock(clock("breached", "2026-11-18T09:00:00Z"), now)).toMatchObject({
      tone: "danger",
      label: expect.stringMatching(/^Dépassé il y a/),
    });
    expect(describeClock(clock("met"), now)).toEqual({ label: "Tenu", tone: "success" });
    expect(describeClock(clock("paused"), now).tone).toBe("muted");
  });

  it("met en avant la première réponse, puis la résolution, puis rien", () => {
    const sla = (fr: SlaClock["state"], res: SlaClock["state"]): Sla => ({
      first_response: clock(fr),
      resolution: clock(res),
      paused: false,
    });

    expect(relevantClock(sla("warning", "ok"))?.metric).toBe("first_response");
    expect(relevantClock(sla("met", "breached"))?.metric).toBe("resolution");
    expect(relevantClock(sla("met", "met"))).toBeNull();
    expect(relevantClock(null)).toBeNull();
  });
});
