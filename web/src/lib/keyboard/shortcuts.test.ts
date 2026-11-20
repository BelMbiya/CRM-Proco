import { describe, expect, it } from "vitest";

import { shortcutKey } from "./shortcuts";

function press(key: string, init: KeyboardEventInit = {}, target?: HTMLElement): KeyboardEvent {
  const event = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...init });
  if (target) Object.defineProperty(event, "target", { value: target });
  return event;
}

describe("shortcutKey", () => {
  it("normalise les lettres en minuscules et garde les symboles", () => {
    expect(shortcutKey(press("N", { shiftKey: true }))).toBe("n");
    expect(shortcutKey(press("j"))).toBe("j");
    expect(shortcutKey(press("?", { shiftKey: true }))).toBe("?");
    expect(shortcutKey(press("/"))).toBe("/");
  });

  it("ignore les combinaisons Ctrl, ⌘ et Alt (réservées au navigateur et à la palette)", () => {
    expect(shortcutKey(press("n", { ctrlKey: true }))).toBeNull();
    expect(shortcutKey(press("n", { metaKey: true }))).toBeNull();
    expect(shortcutKey(press("n", { altKey: true }))).toBeNull();
  });

  it("ignore la frappe dans un champ, une zone de texte, une liste ou un élément éditable", () => {
    const editable = document.createElement("div");
    editable.setAttribute("contenteditable", "true");

    for (const target of [
      document.createElement("input"),
      document.createElement("textarea"),
      document.createElement("select"),
      editable,
    ]) {
      expect(shortcutKey(press("n", {}, target))).toBeNull();
    }
  });

  it("reste actif sur une case à cocher ou un bouton", () => {
    const checkbox = document.createElement("input");
    checkbox.type = "checkbox";
    expect(shortcutKey(press("j", {}, checkbox))).toBe("j");
    expect(shortcutKey(press("j", {}, document.createElement("button")))).toBe("j");
  });

  it("ignore la composition (IME), un événement déjà traité et un événement sans touche", () => {
    expect(shortcutKey(press("n", { isComposing: true }))).toBeNull();

    const handled = press("n");
    handled.preventDefault();
    expect(shortcutKey(handled)).toBeNull();

    // Remplissage automatique de Chrome : `key` absent.
    expect(shortcutKey(new KeyboardEvent("keydown"))).toBeNull();
  });

  it("se tait quand une fenêtre modale est ouverte", () => {
    const dialog = document.createElement("div");
    dialog.setAttribute("role", "dialog");
    dialog.setAttribute("aria-modal", "true");
    document.body.append(dialog);

    expect(shortcutKey(press("n"))).toBeNull();
    dialog.remove();
    expect(shortcutKey(press("n"))).toBe("n");
  });
});
