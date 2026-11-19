/**
 * Machine à états de l'activation de la double authentification.
 *
 *   intro ──START──▶ intro(starting) ──STARTED──▶ scan ──VERIFIED──▶ recovery ──FINISH──▶ done
 *            ◀──START_FAILED──┘          ▲  │VERIFY / VERIFY_FAILED
 *                                        └──┘
 *
 * Union discriminée : chaque étape ne porte que ses propres données. Des combinaisons
 * impossibles (codes de récupération sans QR code, vérification pendant le démarrage…) ne sont
 * pas représentables. Fonction de transition pure : un événement sans sens dans l'état
 * courant est ignoré (même référence renvoyée), ce qui neutralise doubles clics et réponses tardives.
 */
export type EnrollmentSetup = { secret: string; otpauth_url: string; qr_svg: string };

export type EnrollmentState =
  | { step: "intro"; starting: boolean }
  | { step: "scan"; setup: EnrollmentSetup; code: string; verifying: boolean; error: string | null }
  | { step: "recovery"; recoveryCodes: string[]; acknowledged: boolean }
  | { step: "done" };

export type EnrollmentEvent =
  | { type: "START" }
  | { type: "STARTED"; setup: EnrollmentSetup }
  | { type: "START_FAILED" }
  | { type: "CODE_CHANGED"; code: string }
  | { type: "VERIFY" }
  | { type: "VERIFIED"; recoveryCodes: string[] }
  | { type: "VERIFY_FAILED"; error: string }
  | { type: "ACKNOWLEDGE"; value: boolean }
  | { type: "FINISH" };

export const TOTP_LENGTH = 6;

export const initialEnrollmentState: EnrollmentState = { step: "intro", starting: false };

export function transition(state: EnrollmentState, event: EnrollmentEvent): EnrollmentState {
  switch (state.step) {
    case "intro":
      if (event.type === "START" && !state.starting) return { step: "intro", starting: true };
      if (event.type === "START_FAILED" && state.starting) return { step: "intro", starting: false };
      if (event.type === "STARTED" && state.starting) {
        return { step: "scan", setup: event.setup, code: "", verifying: false, error: null };
      }
      return state;

    case "scan":
      if (event.type === "CODE_CHANGED" && !state.verifying) return { ...state, code: event.code, error: null };
      if (event.type === "VERIFY" && !state.verifying && state.code.length === TOTP_LENGTH) {
        return { ...state, verifying: true, error: null };
      }
      if (event.type === "VERIFY_FAILED" && state.verifying) {
        return { ...state, verifying: false, code: "", error: event.error };
      }
      if (event.type === "VERIFIED" && state.verifying) {
        return { step: "recovery", recoveryCodes: event.recoveryCodes, acknowledged: false };
      }
      return state;

    case "recovery":
      if (event.type === "ACKNOWLEDGE") return { ...state, acknowledged: event.value };
      if (event.type === "FINISH" && state.acknowledged) return { step: "done" };
      return state;

    case "done":
      return state;
  }
}
