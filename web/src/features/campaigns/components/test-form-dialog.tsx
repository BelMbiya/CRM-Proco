"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, PlayIcon } from "lucide-react";
import { useState } from "react";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";

import { questionnaireVersionQuery } from "../api";

import { QuestionnairePreview } from "./questionnaire-preview";

/**
 * « Tester le formulaire » : la version FIGÉE de la campagne, dans l'aperçu agent interactif
 * (conditions, effets des choix, script). Rien n'est enregistré ; utile au gestionnaire qui ne
 * fait pas partie des équipes d'appel, ou avant l'ouverture de la campagne.
 */
export function TestFormDialog({
  questionnaireId,
  number,
  name,
}: {
  questionnaireId: string;
  number: number;
  name: string;
}) {
  const [open, setOpen] = useState(false);
  const version = useQuery({ ...questionnaireVersionQuery(questionnaireId, number), enabled: open });

  return (
    <>
      <Button variant="outline" size="sm" className="w-fit" onClick={() => setOpen(true)}>
        <PlayIcon data-icon="inline-start" />
        Tester le formulaire
      </Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>
              {name} · v{number}
            </DialogTitle>
            <DialogDescription>
              Le formulaire tel que l&apos;agent le remplit pendant l&apos;appel. Essayez les choix : conditions et
              effets s&apos;appliquent, rien n&apos;est enregistré.
            </DialogDescription>
          </DialogHeader>
          {version.isError ? (
            <Alert variant="destructive">
              <AlertCircleIcon />
              <AlertDescription>Impossible de charger le questionnaire.</AlertDescription>
            </Alert>
          ) : version.data ? (
            <QuestionnairePreview definition={version.data.definition} />
          ) : (
            <Skeleton className="h-72 w-full" />
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
