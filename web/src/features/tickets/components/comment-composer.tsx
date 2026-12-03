"use client";

import { FileIcon, HistoryIcon, LockIcon, MessageSquareIcon, PaperclipIcon, SaveIcon, XIcon } from "lucide-react";
import { useRef, useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Field, FieldError } from "@/components/ui/field";
import { Kbd } from "@/components/ui/kbd";
import { Spinner } from "@/components/ui/spinner";
import { Textarea } from "@/components/ui/textarea";
import { isApiError } from "@/lib/api/errors";
import { readDraft, useDraftWriter } from "@/lib/drafts";
import { useShortcuts } from "@/lib/keyboard/use-shortcuts";
import { cn } from "@/lib/utils";

import { useAddTicketComment, useUploadAttachment } from "../api";
import { ACCEPT_ATTRIBUTE, MAX_FILES_PER_MESSAGE, attachmentProblem, formatFileSize } from "../attachments";
import { ticketActionError } from "../errors";

const MAX_LENGTH = 10_000;

type Draft = { body: string; internal: boolean };

/**
 * Le brouillon garde le texte ET son type : une note interne restaurée ne doit jamais
 * redevenir, par défaut, un échange qui figure au PV.
 */
function restoreDraft(ticketId: string): Draft | null {
  const raw = readDraft(`comment:${ticketId}`);
  if (raw === null) return null;
  try {
    const parsed: unknown = JSON.parse(raw);
    if (
      typeof parsed === "object" &&
      parsed !== null &&
      typeof (parsed as Draft).body === "string" &&
      typeof (parsed as Draft).internal === "boolean"
    ) {
      return { body: (parsed as Draft).body.slice(0, MAX_LENGTH), internal: (parsed as Draft).internal };
    }
  } catch {
    // Brouillon illisible : ignoré.
  }
  return null;
}

/**
 * Compte rendu d'un échange avec le client (rien ne lui est envoyé) ou note interne (équipe), avec pièces
 * jointes facultatives. `R` place le curseur dans la zone de saisie ; le texte est conservé
 * localement (brouillon) jusqu'à l'enregistrement. La distinction échange / note est visible avant (couleur +
 * cadenas). Ctrl+Entrée enregistre. Les fichiers partent après le message et lui sont rattachés ;
 * sans texte, ils sont joints directement au ticket.
 */
export function CommentComposer({ ticketId }: { ticketId: string }) {
  const comment = useAddTicketComment(ticketId);
  const upload = useUploadAttachment(ticketId);
  const picker = useRef<HTMLInputElement>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);
  const [restored] = useState(() => restoreDraft(ticketId));
  const [body, setBody] = useState(restored?.body ?? "");
  const [internal, setInternal] = useState(restored?.internal ?? false);
  const [showRestored, setShowRestored] = useState(restored !== null);
  const draft = useDraftWriter(`comment:${ticketId}`);

  useShortcuts({ r: () => textarea.current?.focus() });

  const update = (next: Draft) => {
    setBody(next.body);
    setInternal(next.internal);
    draft.save(next.body.trim() === "" ? "" : JSON.stringify(next));
  };
  const [files, setFiles] = useState<File[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [sending, setSending] = useState(false);

  const addFiles = (selected: FileList | null) => {
    if (!selected) return;

    const accepted: File[] = [];
    for (const file of Array.from(selected)) {
      const problem = attachmentProblem(file);
      if (problem) toast.error(problem);
      else accepted.push(file);
    }

    setFiles((current) => {
      const next = [...current, ...accepted];
      if (next.length > MAX_FILES_PER_MESSAGE) toast.error(`${MAX_FILES_PER_MESSAGE} fichiers au plus par message.`);
      return next.slice(0, MAX_FILES_PER_MESSAGE);
    });
    if (picker.current) picker.current.value = "";
  };

  const send = async () => {
    const trimmed = body.trim();
    if (trimmed === "" && files.length === 0) {
      setError("Écrivez un message ou joignez un fichier.");
      return;
    }

    setSending(true);
    try {
      const created = trimmed === "" ? null : await comment.mutateAsync({ body: trimmed, is_internal: internal });

      // Envoi séquentiel : un échec n'empêche pas les autres et chaque erreur est nommée.
      const failed: File[] = [];
      for (const file of files) {
        try {
          await upload.mutateAsync({ file, commentId: created?.id });
        } catch (cause) {
          failed.push(file);
          toast.error(
            `${file.name} : ${isApiError(cause) ? (cause.firstFieldError("file") ?? cause.message) : "envoi impossible."}`,
          );
        }
      }

      setBody("");
      draft.discard();
      setShowRestored(false);
      setFiles(failed);
      setError(null);
      if (created || failed.length < files.length) {
        toast.success(
          created ? (internal ? "Note interne ajoutée." : "Échange client enregistré.") : "Fichiers joints au ticket.",
        );
      }
    } catch (cause) {
      if (isApiError(cause) && cause.firstFieldError("body")) setError(cause.firstFieldError("body") ?? null);
      else toast.error(ticketActionError(cause));
    } finally {
      setSending(false);
    }
  };

  return (
    <form
      noValidate
      onSubmit={(event) => {
        event.preventDefault();
        void send();
      }}
      className={cn(
        "grid gap-3 rounded-lg border p-3 transition-colors",
        internal ? "border-warning/50 bg-warning/5" : "bg-card",
      )}
    >
      <div role="radiogroup" aria-label="Type de message" className="flex gap-1">
        {[
          { value: false, label: "Échange client", icon: MessageSquareIcon },
          { value: true, label: "Note interne", icon: LockIcon },
        ].map((option) => (
          <button
            key={option.label}
            type="button"
            role="radio"
            aria-checked={internal === option.value}
            onClick={() => update({ body, internal: option.value })}
            className={cn(
              "inline-flex h-7 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
              internal === option.value
                ? option.value
                  ? "bg-warning/20 text-warning-foreground dark:text-warning"
                  : "bg-secondary text-foreground"
                : "text-muted-foreground hover:text-foreground",
            )}
          >
            <option.icon className="size-3.5" aria-hidden />
            {option.label}
          </button>
        ))}
      </div>

      <Field data-invalid={error ? true : undefined}>
        <Textarea
          ref={textarea}
          aria-keyshortcuts="R"
          aria-label={internal ? "Note interne" : "Échange client"}
          rows={3}
          maxLength={MAX_LENGTH}
          placeholder={internal ? "Visible uniquement par l'équipe…" : "Ce qui a été dit au client ou fait pour lui…"}
          value={body}
          aria-invalid={error ? true : undefined}
          className="resize-y bg-background"
          onChange={(event) => {
            update({ body: event.target.value, internal });
            if (error) setError(null);
          }}
          onKeyDown={(event) => {
            if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
              event.preventDefault();
              void send();
            }
          }}
        />
        <FieldError>{error}</FieldError>
        {!internal && (
          <p className="text-xs text-muted-foreground">
            Compte rendu conservé dans le ticket et son PV. Rien n&apos;est envoyé au client.
          </p>
        )}
        {showRestored && (
          <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
            <HistoryIcon className="size-3.5" aria-hidden />
            Brouillon restauré.
            <button
              type="button"
              className="underline underline-offset-2 hover:text-foreground"
              onClick={() => {
                setBody("");
                setInternal(false);
                draft.discard();
                setShowRestored(false);
              }}
            >
              Effacer
            </button>
          </p>
        )}
      </Field>

      {files.length > 0 && (
        <ul className="flex flex-wrap gap-2" aria-label="Fichiers à joindre">
          {files.map((file, index) => (
            <li
              key={`${file.name}-${index}`}
              className="inline-flex max-w-full items-center gap-2 rounded-md border bg-background py-1 pr-1 pl-2 text-xs"
            >
              <FileIcon className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
              <span className="truncate">{file.name}</span>
              <span className="text-muted-foreground tabular-nums">{formatFileSize(file.size)}</span>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                className="size-6"
                aria-label={`Retirer ${file.name}`}
                onClick={() => setFiles((current) => current.filter((_, i) => i !== index))}
              >
                <XIcon />
              </Button>
            </li>
          ))}
        </ul>
      )}

      <div className="flex items-center justify-between gap-2">
        <div className="flex items-center gap-3">
          <input
            ref={picker}
            type="file"
            multiple
            accept={ACCEPT_ATTRIBUTE}
            className="sr-only"
            tabIndex={-1}
            aria-hidden
            onChange={(event) => addFiles(event.target.files)}
          />
          <Button
            type="button"
            variant="ghost"
            size="sm"
            disabled={files.length >= MAX_FILES_PER_MESSAGE}
            onClick={() => picker.current?.click()}
          >
            <PaperclipIcon data-icon="inline-start" />
            Joindre
          </Button>
          <span className="hidden items-center gap-1 text-xs text-muted-foreground md:flex">
            <Kbd>Ctrl</Kbd> + <Kbd>Entrée</Kbd> pour enregistrer
          </span>
        </div>
        <Button type="submit" size="sm" disabled={sending}>
          {sending ? <Spinner data-icon="inline-start" /> : <SaveIcon data-icon="inline-start" />}
          {internal ? "Ajouter la note" : "Enregistrer"}
        </Button>
      </div>
    </form>
  );
}
