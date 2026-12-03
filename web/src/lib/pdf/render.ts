"use client";

import type { PdfDefinition } from "./pdfmake";

/**
 * Rendu d'un document pdfmake en PDF via un Web Worker unique, créé à la première demande.
 * Chaque demande a son identifiant : plusieurs générations peuvent être en cours sans mélange.
 */
type Pending = { resolve: (blob: Blob) => void; reject: (error: Error) => void };

let worker: Worker | null = null;
let sequence = 0;
const pending = new Map<number, Pending>();

function getWorker(): Worker {
  if (worker) return worker;

  worker = new Worker(new URL("./pdf.worker.ts", import.meta.url), { type: "module" });
  worker.onmessage = (event: MessageEvent<{ id: number; bytes?: Uint8Array<ArrayBuffer>; error?: string }>) => {
    const request = pending.get(event.data.id);
    if (!request) return;
    pending.delete(event.data.id);

    if (event.data.bytes) request.resolve(new Blob([event.data.bytes], { type: "application/pdf" }));
    else request.reject(new Error(event.data.error ?? "Génération impossible."));
  };
  worker.onerror = (event: ErrorEvent) => {
    // Worker perdu (erreur de chargement) : toutes les demandes en cours échouent proprement,
    // avec la cause réelle dans la console (diagnostic) et un message clair pour l'utilisateur.
    console.error("Générateur de PDF :", event.message || event);
    for (const request of pending.values()) request.reject(new Error("Le générateur de PDF n'a pas pu démarrer."));
    pending.clear();
    worker?.terminate();
    worker = null;
  };

  return worker;
}

/** Le document ne contient que des données (clonables) : jamais de fonction. */
export function renderPdf(document: PdfDefinition): Promise<Blob> {
  const id = ++sequence;
  return new Promise((resolve, reject) => {
    pending.set(id, { resolve, reject });
    try {
      getWorker().postMessage({ id, document });
    } catch (cause) {
      // Document non transmissible (ex. une fonction : DataCloneError) : échec net, sans fuite.
      pending.delete(id);
      console.error("Générateur de PDF :", cause);
      reject(new Error("Le document PDF n'a pas pu être transmis au générateur."));
    }
  });
}
