import { NextRequest } from "next/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { onRequestError } from "@/instrumentation";
import { proxy } from "@/proxy";

import { log } from "./logger";
import { REQUEST_ID_HEADER, isAcceptableRequestId, resolveRequestId } from "./request-id";

let lines: string[] = [];

beforeEach(() => {
  lines = [];
  vi.spyOn(process.stdout, "write").mockImplementation((chunk: string | Uint8Array) => {
    lines.push(String(chunk));
    return true;
  });
  vi.spyOn(process.stderr, "write").mockImplementation((chunk: string | Uint8Array) => {
    lines.push(String(chunk));
    return true;
  });
});

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllEnvs();
});

const parsed = () => lines.map((line) => JSON.parse(line) as Record<string, unknown>);

describe("identifiant de requête", () => {
  it("accepte un UUID ou un ULID, rien d'autre", () => {
    expect(isAcceptableRequestId("7b0f4c6e-2d3a-4f1b-9c8e-5a6d7e8f9a0b")).toBe(true);
    expect(isAcceptableRequestId("01JF8Z6Q4M3T7V2W9X5Y1A0BCD")).toBe(true);
    expect(isAcceptableRequestId("01JF8Z6Q4M3T7V2W9X5Y1A0BCD\nfaux")).toBe(false);
    expect(isAcceptableRequestId('{"level":"error"}')).toBe(false);
    expect(isAcceptableRequestId("A".repeat(10_000))).toBe(false);
    expect(isAcceptableRequestId(null)).toBe(false);
  });

  it("génère un nouvel identifiant si l'entrant est absent ou forgé", () => {
    expect(resolveRequestId("01JF8Z6Q4M3T7V2W9X5Y1A0BCD")).toBe("01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
    expect(isAcceptableRequestId(resolveRequestId("forgé\r\n"))).toBe(true);
    expect(resolveRequestId(null)).not.toBe(resolveRequestId(null));
  });
});

describe("logger JSON", () => {
  it("écrit une ligne JSON par événement, horodatée, avec niveau et message", () => {
    log.info("page.request", { path: "/tickets" });

    expect(lines).toHaveLength(1);
    expect(lines[0]!.endsWith("\n")).toBe(true);
    expect(parsed()[0]).toMatchObject({ level: "info", msg: "page.request", path: "/tickets", service: "web" });
    expect(Date.parse(String(parsed()[0]!.time))).not.toBeNaN();
  });

  it("🛡️ masque les secrets à toute profondeur et neutralise les retours à la ligne", () => {
    log.error("échec", { password: "P@ss", nested: { Authorization: "Bearer x", cookie: "s=1" }, note: "a\nb" });

    expect(lines).toHaveLength(1);
    expect(lines[0]).not.toContain("P@ss");
    expect(lines[0]).not.toContain("Bearer");
    expect(lines[0]).not.toContain("s=1");
    expect(parsed()[0]).toMatchObject({ level: "error", note: "a\nb", nested: { Authorization: "[masqué]" } });
  });

  it("sérialise une erreur sans pile hors développement", () => {
    vi.stubEnv("NODE_ENV", "production");
    log.error("erreur", { error: new Error("panne") });

    expect(parsed()[0]).toMatchObject({ error: { name: "Error", message: "panne" } });
    expect(JSON.stringify(parsed()[0])).not.toContain("at ");
  });
});

describe("proxy", () => {
  it("reprend un identifiant valide et le renvoie au navigateur", () => {
    const request = new NextRequest("http://localhost:3000/tickets", {
      headers: { [REQUEST_ID_HEADER]: "01JF8Z6Q4M3T7V2W9X5Y1A0BCD" },
    });

    expect(proxy(request).headers.get(REQUEST_ID_HEADER)).toBe("01JF8Z6Q4M3T7V2W9X5Y1A0BCD");
  });

  it("🛡️ remplace un identifiant forgé", () => {
    const request = new NextRequest("http://localhost:3000/tickets", {
      headers: { [REQUEST_ID_HEADER]: "<script>alert(1)</script>" },
    });
    const id = proxy(request).headers.get(REQUEST_ID_HEADER);

    expect(isAcceptableRequestId(id)).toBe(true);
  });

  it("journalise la page en production, sans la query string (données personnelles)", () => {
    vi.stubEnv("NODE_ENV", "production");
    proxy(new NextRequest("http://localhost:3000/clients?telephone=0815698378"));

    const entry = parsed().find((line) => line.msg === "page.request");
    expect(entry).toMatchObject({ method: "GET", path: "/clients" });
    expect(lines.join("")).not.toContain("0815698378");
  });
});

describe("erreurs serveur Next.js", () => {
  it("journalise l'erreur avec l'identifiant de la requête, la route et le digest", async () => {
    const error = Object.assign(new Error("rendu impossible"), { digest: "123" });

    await onRequestError(
      error,
      { path: "/tickets?q=secret", method: "GET", headers: { [REQUEST_ID_HEADER]: "01JF8Z6Q4M3T7V2W9X5Y1A0BCD" } },
      {
        routerKind: "App Router",
        routePath: "/(app)/tickets",
        routeType: "render",
        renderSource: "react-server-components",
        revalidateReason: undefined,
      },
    );

    const entry = parsed().find((line) => line.msg === "next.request_error");
    expect(entry).toMatchObject({
      level: "error",
      request_id: "01JF8Z6Q4M3T7V2W9X5Y1A0BCD",
      route: "/(app)/tickets",
      route_type: "render",
      digest: "123",
    });
    expect(lines.join("")).not.toContain("secret");
  });
});
