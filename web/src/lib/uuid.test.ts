import { afterEach, describe, expect, it, vi } from "vitest";

import { randomUuid } from "./uuid";

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

describe("randomUuid", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("produit un UUID v4", () => {
    expect(randomUuid()).toMatch(UUID_V4);
  });

  it("fonctionne en HTTP sur une adresse IP, où crypto.randomUUID n'existe pas", () => {
    const { crypto } = globalThis;
    vi.stubGlobal("crypto", { getRandomValues: crypto.getRandomValues.bind(crypto) });

    const values = new Set(Array.from({ length: 500 }, () => randomUuid()));

    expect(values.size).toBe(500);
    for (const value of values) expect(value).toMatch(UUID_V4);
  });
});
