/**
 * Machine à états de la vérification en deux étapes à la connexion.
 *
 *   entering(totp|recovery) ──SUBMIT──▶ submitting ──SUCCEEDED──▶ succeeded
 *        ▲  │SWITCH_METHOD                │REJECTED / FAILED
 *        └──┴─────────────────────────────┘
 *                                          └──EXPIRED──▶ expired (définitif : se reconnecter)
 *
 * Pendant l'envoi, aucune saisie ni nouvelle soumission n'est possible : un double clic ou
 * la complétion automatique du champ OTP ne déclenchent qu'une requête.
 */
export type ChallengeMethod = "totp" | "recovery";

export type ChallengeState =
  | {
      status: "entering";
      method: ChallengeMethod;
      input: string;
      fieldError: string | null;
      formError: string | null;
    }
  | { status: "submitting"; method: ChallengeMethod; input: string }
  | { status: "succeeded" }
  | { status: "expired" };

export type ChallengeEvent =
  | { type: "INPUT_CHANGED"; value: string }
  | { type: "SWITCH_METHOD" }
  | { type: "SUBMIT" }
  | { type: "SUCCEEDED" }
  | { type: "REJECTED"; fieldError: string }
  | { type: "FAILED"; formError: string }
  | { type: "EXPIRED" };

const TOTP_PATTERN = /^\d{6}$/;

export const initialChallengeState: ChallengeState = {
  status: "entering",
  method: "totp",
  input: "",
  fieldError: null,
  formError: null,
};

export function canSubmit(state: ChallengeState): boolean {
  if (state.status !== "entering") return false;

  return state.method === "totp" ? TOTP_PATTERN.test(state.input) : state.input.trim() !== "";
}

/** Corps de la requête correspondant à l'envoi en cours. */
export function submittedPayload(state: ChallengeState): { code: string } | { recovery_code: string } | null {
  if (state.status !== "submitting") return null;

  return state.method === "totp" ? { code: state.input } : { recovery_code: state.input.trim() };
}

export function transition(state: ChallengeState, event: ChallengeEvent): ChallengeState {
  switch (state.status) {
    case "entering":
      switch (event.type) {
        case "INPUT_CHANGED":
          return { ...state, input: event.value, fieldError: null };
        case "SWITCH_METHOD":
          return {
            status: "entering",
            method: state.method === "totp" ? "recovery" : "totp",
            input: "",
            fieldError: null,
            formError: null,
          };
        case "SUBMIT":
          return canSubmit(state) ? { status: "submitting", method: state.method, input: state.input } : state;
        default:
          return state;
      }

    case "submitting":
      switch (event.type) {
        case "SUCCEEDED":
          return { status: "succeeded" };
        case "EXPIRED":
          return { status: "expired" };
        case "REJECTED":
          return { status: "entering", method: state.method, input: "", fieldError: event.fieldError, formError: null };
        case "FAILED":
          return { status: "entering", method: state.method, input: "", fieldError: null, formError: event.formError };
        default:
          return state;
      }

    case "succeeded":
    case "expired":
      return state;
  }
}
