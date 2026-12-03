"use client";

import { PlusIcon, XIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { FieldError } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { type Language, languagesProblem } from "@/features/customers/languages";
import { isApiError } from "@/lib/api/errors";

import { useUpdateSettings } from "../api";

/**
 * Langues proposées aux clients (US-3.9) : fiche client, questions liées des questionnaires,
 * poste d'appel. Retirer une langue n'efface aucune fiche : la valeur reste affichée par son code.
 */
export function LanguagesCard({ languages, editable }: { languages: Language[]; editable: boolean }) {
  const router = useRouter();
  const update = useUpdateSettings();
  const [rows, setRows] = useState<Language[]>(languages);
  const [error, setError] = useState<string | null>(null);

  const set = (index: number, patch: Partial<Language>) =>
    setRows((current) => current.map((row, i) => (i === index ? { ...row, ...patch } : row)));

  const save = async () => {
    const cleaned = rows.map((row) => ({ code: row.code.trim().toLowerCase(), label: row.label.trim() }));
    const problem = languagesProblem(cleaned);
    setError(problem);
    if (problem) return;

    try {
      await update.mutateAsync({ customer_languages: cleaned });
      toast.success("Langues enregistrées.");
      router.refresh();
    } catch (cause) {
      setError(
        isApiError(cause) ? (cause.fieldErrors.customer_languages?.[0] ?? cause.message) : "Enregistrement impossible.",
      );
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Langues des clients</CardTitle>
        <CardDescription>
          Proposées sur la fiche client et dans les questions « langue » des campagnes. Code : 2 ou 3 lettres (ISO 639).
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-2">
        {rows.map((row, index) => (
          <div key={index} className="grid grid-cols-[5rem_1fr_auto] items-center gap-2">
            <Input
              aria-label={`Code de la langue ${index + 1}`}
              className="font-mono lowercase"
              maxLength={3}
              value={row.code}
              disabled={!editable}
              onChange={(event) => set(index, { code: event.target.value })}
            />
            <Input
              aria-label={`Libellé de la langue ${index + 1}`}
              maxLength={40}
              value={row.label}
              disabled={!editable}
              onChange={(event) => set(index, { label: event.target.value })}
            />
            {editable && (
              <Button
                variant="ghost"
                size="icon"
                aria-label={`Retirer ${row.label || "cette langue"}`}
                disabled={rows.length <= 1}
                onClick={() => setRows((current) => current.filter((_, i) => i !== index))}
              >
                <XIcon />
              </Button>
            )}
          </div>
        ))}
        {editable && rows.length < 20 && (
          <Button
            variant="outline"
            size="sm"
            className="w-fit"
            onClick={() => setRows((current) => [...current, { code: "", label: "" }])}
          >
            <PlusIcon data-icon="inline-start" />
            Ajouter une langue
          </Button>
        )}
        <FieldError>{error}</FieldError>
      </CardContent>
      {editable && (
        <CardFooter className="justify-end">
          <Button onClick={() => void save()} disabled={update.isPending}>
            {update.isPending && <Spinner data-icon="inline-start" />}
            Enregistrer les langues
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}
