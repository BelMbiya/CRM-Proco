import { describe, expect, it } from "vitest";

import { MAX_ATTACHMENT_BYTES, attachmentDownloadUrl, attachmentProblem, formatFileSize } from "./attachments";

describe("pièces jointes", () => {
  it.each(["facture.pdf", "photo.JPG", "capture.png", "courrier.docx", "releve.xlsx"])("accepte %s", (name) => {
    expect(attachmentProblem({ name, size: 1000 })).toBeNull();
  });

  it.each(["virus.exe", "macro.docm", "vieux.doc", "page.html", "logo.svg", "sans-extension"])("refuse %s", (name) => {
    expect(attachmentProblem({ name, size: 1000 })).toMatch(/type non accepté/);
  });

  it("refuse un fichier vide ou de plus de 10 Mo", () => {
    expect(attachmentProblem({ name: "a.pdf", size: 0 })).toMatch(/vide/);
    expect(attachmentProblem({ name: "a.pdf", size: MAX_ATTACHMENT_BYTES + 1 })).toMatch(/10 Mo/);
    expect(attachmentProblem({ name: "a.pdf", size: MAX_ATTACHMENT_BYTES })).toBeNull();
  });

  it("formate les tailles", () => {
    expect(formatFileSize(512)).toBe("512 o");
    expect(formatFileSize(1536)).toBe("1,5 Ko");
    expect(formatFileSize(10 * 1024 * 1024)).toBe("10 Mo");
  });

  it("🛡️ encode les identifiants dans le lien de téléchargement", () => {
    expect(attachmentDownloadUrl("a/../b", "c?d")).toContain("/tickets/a%2F..%2Fb/attachments/c%3Fd");
  });
});
