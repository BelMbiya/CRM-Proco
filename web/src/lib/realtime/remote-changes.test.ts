import { describe, expect, it, vi } from "vitest";

import { describeRemoteChange, remoteChanges } from "./remote-changes";

describe("modifications distantes", () => {
  it("mémorise, notifie les abonnés, puis s'efface", () => {
    const listener = vi.fn();
    const unsubscribe = remoteChanges.subscribe(listener);

    remoteChanges.record("t1", { actor: "Awa Diallo", action: "commented", at: 1 });
    expect(remoteChanges.get("t1")?.actor).toBe("Awa Diallo");
    expect(listener).toHaveBeenCalledTimes(1);

    remoteChanges.dismiss("t1");
    expect(remoteChanges.get("t1")).toBeNull();
    expect(listener).toHaveBeenCalledTimes(2);

    unsubscribe();
    remoteChanges.record("t1", { actor: "x", action: "updated", at: 2 });
    expect(listener).toHaveBeenCalledTimes(2);
    remoteChanges.dismiss("t1");
  });

  it("décrit l'action en français", () => {
    expect(describeRemoteChange({ actor: "Awa", action: "transitioned", at: 0 })).toBe("Awa a changé le statut");
    expect(describeRemoteChange({ actor: "Awa", action: "inconnue", at: 0 })).toBe("Awa a modifié ce ticket");
  });
});
