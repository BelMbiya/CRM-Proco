"use client";

import { PlusIcon, Trash2Icon, XIcon } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { FieldError } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Spinner } from "@/components/ui/spinner";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { PRIORITY_LABELS, TICKET_PRIORITIES } from "@/features/tickets/model";
import { isApiError } from "@/lib/api/errors";

import { type CompanySettings, useUpdateSettings } from "../api";
import {
  type BusinessHours,
  WEEKDAYS,
  dayProblem,
  formatHoliday,
  hoursProblem,
  hoursToMinutes,
  minutesToHours,
  parseHoliday,
} from "../sla-model";

type Targets = Record<string, { first_response: string; resolution: string }>;

function toTargetDraft(targets: CompanySettings["sla_targets"]): Targets {
  return Object.fromEntries(
    TICKET_PRIORITIES.map((priority) => [
      priority,
      {
        first_response: minutesToHours(targets[priority]?.first_response ?? 60),
        resolution: minutesToHours(targets[priority]?.resolution ?? 240),
      },
    ]),
  );
}

/**
 * Délais de traitement (US-2.1) : horaires ouvrés, jours fériés et cibles par priorité.
 * Les nouvelles cibles s'appliquent aux tickets créés ensuite (ou reclassés).
 */
export function SlaSettingsCard({ settings, editable }: { settings: CompanySettings; editable: boolean }) {
  const update = useUpdateSettings();
  const [hours, setHours] = useState<BusinessHours>(settings.business_hours);
  const [holidays, setHolidays] = useState<string[]>(settings.holidays);
  const [holidayInput, setHolidayInput] = useState("");
  const [targets, setTargets] = useState<Targets>(() => toTargetDraft(settings.sla_targets));
  const [error, setError] = useState<string | null>(null);

  const setDay = (day: string, ranges: string[][]) => setHours((current) => ({ ...current, [day]: ranges }));

  const addHoliday = () => {
    const parsed = parseHoliday(holidayInput);
    if (!parsed) {
      setError("Jour férié : JJ/MM (chaque année) ou JJ/MM/AAAA (une fois).");
      return;
    }
    setHolidays((current) => (current.includes(parsed) ? current : [...current, parsed].sort()));
    setHolidayInput("");
    setError(null);
  };

  const save = async () => {
    const problem =
      hoursProblem(hours) ?? WEEKDAYS.map((day) => dayProblem(hours[day.key] ?? [])).find((p) => p !== null) ?? null;
    if (problem) {
      setError(problem);
      return;
    }

    const slaTargets: CompanySettings["sla_targets"] = {};
    for (const priority of TICKET_PRIORITIES) {
      const first = hoursToMinutes(targets[priority]!.first_response);
      const resolution = hoursToMinutes(targets[priority]!.resolution);
      if (first === null || resolution === null || resolution < first) {
        setError(
          `Délais de la priorité « ${PRIORITY_LABELS[priority]} » : la résolution doit suivre la première réponse.`,
        );
        return;
      }
      slaTargets[priority] = { first_response: first, resolution };
    }

    try {
      await update.mutateAsync({ business_hours: hours, holidays, sla_targets: slaTargets });
      setError(null);
      toast.success("Délais de traitement enregistrés.");
    } catch (cause) {
      setError(
        isApiError(cause)
          ? (cause.firstFieldError("business_hours") ??
              cause.firstFieldError("holidays") ??
              cause.firstFieldError("sla_targets") ??
              cause.message)
          : "Enregistrement impossible.",
      );
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Délais de traitement (SLA)</CardTitle>
        <CardDescription>
          Les délais se comptent en heures ouvrées, dans le fuseau de l&apos;entreprise ; l&apos;attente du client
          suspend l&apos;horloge.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-8">
        <fieldset disabled={!editable} className="grid gap-3">
          <legend className="mb-2 font-medium">Horaires d&apos;ouverture</legend>
          {WEEKDAYS.map((day) => {
            const ranges = hours[day.key] ?? [];
            const open = ranges.length > 0;

            return (
              <div key={day.key} className="grid gap-2 sm:grid-cols-[8rem_1fr] sm:items-start">
                <label className="flex items-center gap-2 pt-1.5 text-sm">
                  <Checkbox
                    checked={open}
                    onCheckedChange={(checked) => setDay(day.key, checked === true ? [["08:00", "17:00"]] : [])}
                  />
                  {day.label}
                </label>
                {open ? (
                  <div className="flex flex-wrap items-center gap-2">
                    {ranges.map((range, index) => (
                      <span key={index} className="inline-flex items-center gap-1">
                        {[0, 1].map((side) => (
                          <Input
                            key={side}
                            type="time"
                            aria-label={`${day.label}, plage ${index + 1}, ${side === 0 ? "début" : "fin"}`}
                            className="h-8 w-28"
                            value={range[side] ?? ""}
                            onChange={(event) => {
                              const next = ranges.map((r) => [...r]);
                              next[index]![side] = event.target.value;
                              setDay(day.key, next);
                            }}
                          />
                        ))}
                        {ranges.length > 1 && (
                          <Button
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={`Retirer la plage ${index + 1} du ${day.label.toLowerCase()}`}
                            onClick={() =>
                              setDay(
                                day.key,
                                ranges.filter((_, i) => i !== index),
                              )
                            }
                          >
                            <Trash2Icon />
                          </Button>
                        )}
                      </span>
                    ))}
                    {ranges.length < 4 && (
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setDay(day.key, [...ranges, ["14:00", "17:00"]])}
                      >
                        <PlusIcon data-icon="inline-start" />
                        Plage
                      </Button>
                    )}
                  </div>
                ) : (
                  <span className="pt-1.5 text-sm text-muted-foreground">Fermé</span>
                )}
              </div>
            );
          })}
        </fieldset>

        <fieldset disabled={!editable} className="grid gap-3">
          <legend className="mb-2 font-medium">Jours fériés</legend>
          <ul className="flex flex-wrap gap-2" aria-label="Jours fériés">
            {holidays.map((holiday) => (
              <li
                key={holiday}
                className="inline-flex items-center gap-1 rounded-md border bg-muted/40 py-0.5 pr-0.5 pl-2 text-sm"
              >
                {formatHoliday(holiday)}
                {editable && (
                  <Button
                    variant="ghost"
                    size="icon"
                    className="size-6"
                    aria-label={`Retirer ${formatHoliday(holiday)}`}
                    onClick={() => setHolidays((current) => current.filter((h) => h !== holiday))}
                  >
                    <XIcon />
                  </Button>
                )}
              </li>
            ))}
          </ul>
          {editable && (
            <div className="flex gap-2">
              <Input
                aria-label="Ajouter un jour férié"
                placeholder="JJ/MM ou JJ/MM/AAAA"
                className="w-48"
                value={holidayInput}
                onChange={(event) => setHolidayInput(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === "Enter") {
                    event.preventDefault();
                    addHoliday();
                  }
                }}
              />
              <Button variant="outline" onClick={addHoliday}>
                Ajouter
              </Button>
            </div>
          )}
        </fieldset>

        <fieldset disabled={!editable} className="grid gap-3">
          <legend className="mb-2 font-medium">Délais cibles (heures ouvrées)</legend>
          <p className="text-sm text-muted-foreground">
            Un ticket ouvert par téléphone compte comme première réponse dès son ouverture.
          </p>
          <div className="overflow-hidden rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Priorité</TableHead>
                  <TableHead>Première réponse</TableHead>
                  <TableHead>Résolution</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {[...TICKET_PRIORITIES].reverse().map((priority) => (
                  <TableRow key={priority}>
                    <TableCell className="font-medium">{PRIORITY_LABELS[priority]}</TableCell>
                    {(["first_response", "resolution"] as const).map((metric) => (
                      <TableCell key={metric}>
                        <Input
                          inputMode="decimal"
                          aria-label={`${PRIORITY_LABELS[priority]} : ${metric === "first_response" ? "première réponse" : "résolution"} (heures)`}
                          className="h-8 w-24 tabular-nums"
                          value={targets[priority]![metric]}
                          onChange={(event) =>
                            setTargets((current) => ({
                              ...current,
                              [priority]: { ...current[priority]!, [metric]: event.target.value },
                            }))
                          }
                        />
                      </TableCell>
                    ))}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </fieldset>

        <FieldError>{error}</FieldError>
      </CardContent>
      {editable && (
        <CardFooter className="justify-end">
          <Button onClick={() => void save()} disabled={update.isPending}>
            {update.isPending && <Spinner data-icon="inline-start" />}
            Enregistrer les délais
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}
