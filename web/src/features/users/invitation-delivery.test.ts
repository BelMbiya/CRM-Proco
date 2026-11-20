import { describe, expect, it } from "vitest";

import { invitationDelivery } from "./model";

const now = new Date("2026-11-20T10:00:00Z");
const future = "2026-11-21T10:00:00+00:00";

describe("état d'envoi de l'invitation", () => {
  it("rien pour un compte activé", () => {
    expect(invitationDelivery(null, now)).toBeNull();
  });

  it("en file : signale qu'un worker arrêté bloque l'envoi", () => {
    expect(invitationDelivery({ expires_at: future, mail_status: "queued", mailed_at: null }, now)).toMatchObject({
      tone: "neutral",
      text: expect.stringMatching(/file d'envoi/),
    });
  });

  it("envoyé, avec la date", () => {
    expect(
      invitationDelivery({ expires_at: future, mail_status: "sent", mailed_at: "2026-11-20T09:00:00+00:00" }, now),
    ).toMatchObject({ tone: "success", text: expect.stringMatching(/^E-mail envoyé le /) });
  });

  it("échec : invite à vérifier la configuration, puis renvoyer", () => {
    expect(invitationDelivery({ expires_at: future, mail_status: "failed", mailed_at: null }, now)?.tone).toBe(
      "danger",
    );
  });

  it("lien expiré : prioritaire sur l'état d'envoi", () => {
    expect(
      invitationDelivery({ expires_at: "2026-11-19T10:00:00+00:00", mail_status: "sent", mailed_at: null }, now)?.text,
    ).toMatch(/expiré/);
  });
});
