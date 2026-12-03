/// <reference lib="webworker" />

import * as pdfMakeModule from "pdfmake/build/pdfmake";
import * as vfsModule from "pdfmake/build/vfs_fonts";

import { type PdfDefinition, resolvePdfMake, resolveVfs, withPageFooter } from "./pdfmake";

/**
 * Rendu PDF hors du fil principal (Web Worker) : l'interface ne se fige jamais, même pour un
 * recueil de plusieurs centaines de pages. Le worker ne reçoit que la description du document
 * (données) et renvoie les octets, transférés sans copie.
 */
// L'instance pdfmake (méthodes sur le prototype), quelle que soit l'interop du bundler.
const pdfMake = resolvePdfMake<typeof pdfMakeModule>(pdfMakeModule);
pdfMake.addVirtualFileSystem(resolveVfs(vfsModule));

declare const self: DedicatedWorkerGlobalScope;

self.onmessage = async (event: MessageEvent<{ id: number; document: PdfDefinition }>) => {
  const { id, document } = event.data;

  try {
    // Le document arrive en données pures ; le pied de page numéroté est reconstruit ici.
    const buffer = await pdfMake.createPdf(withPageFooter(document)).getBuffer();
    const bytes = new Uint8Array(buffer);
    self.postMessage({ id, bytes }, [bytes.buffer]);
  } catch (cause) {
    self.postMessage({ id, error: cause instanceof Error ? cause.message : "Génération impossible." });
  }
};
