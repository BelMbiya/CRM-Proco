/// <reference lib="webworker" />

import * as pdfMake from "pdfmake/build/pdfmake";
import vfs from "pdfmake/build/vfs_fonts";
import type { TDocumentDefinitions } from "pdfmake/interfaces";

/**
 * Rendu PDF hors du fil principal (Web Worker) : l'interface ne se fige jamais, même pour un
 * recueil de plusieurs centaines de pages. Le worker ne reçoit que la description du document
 * (données) et renvoie les octets, transférés sans copie.
 */
pdfMake.addVirtualFileSystem(vfs);

declare const self: DedicatedWorkerGlobalScope;

self.onmessage = async (event: MessageEvent<{ id: number; document: TDocumentDefinitions }>) => {
  const { id, document } = event.data;

  try {
    const buffer = await pdfMake.createPdf(document).getBuffer();
    const bytes = new Uint8Array(buffer);
    self.postMessage({ id, bytes }, [bytes.buffer]);
  } catch (cause) {
    self.postMessage({ id, error: cause instanceof Error ? cause.message : "Génération impossible." });
  }
};
