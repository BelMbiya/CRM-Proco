import { beforeEach, describe, expect, it, vi } from "vitest";

import { readCookie, refreshCsrfCookie } from "./csrf";
import { ApiError } from "./errors";

describe("jeton CSRF", () => {
  beforeEach(() => vi.stubGlobal("fetch", vi.fn()));

  it("lit et décode le cookie XSRF-TOKEN", () => {
    document.cookie = "XSRF-TOKEN=a%3Db; path=/";

    expect(readCookie("XSRF-TOKEN")).toBe("a=b");
    expect(readCookie("absent")).toBeNull();
  });

  it("transforme une coupure réseau en ApiError « network » (message lisible)", async () => {
    vi.mocked(fetch).mockRejectedValueOnce(new TypeError("Failed to fetch"));

    const error = await refreshCsrfCookie().catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).slug).toBe("network");
  });

  it("permet un nouvel essai après un échec (pas de promesse rejetée gardée en mémoire)", async () => {
    vi.mocked(fetch)
      .mockRejectedValueOnce(new TypeError("Failed to fetch"))
      .mockResolvedValueOnce(new Response(null, { status: 204 }));

    await refreshCsrfCookie().catch(() => undefined);

    await expect(refreshCsrfCookie()).resolves.toBeUndefined();
    expect(fetch).toHaveBeenCalledTimes(2);
  });
});
