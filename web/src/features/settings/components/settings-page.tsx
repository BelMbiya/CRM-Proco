"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, CheckIcon, ImageIcon, Trash2Icon, TriangleAlertIcon, UploadIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { toast } from "sonner";

import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { AA_NORMAL_TEXT, contrastRatio, isHexColor } from "@/lib/color";
import { cn } from "@/lib/utils";

import { LanguagesCard } from "./languages-card";
import { SlaSettingsCard } from "./sla-settings-card";
import { settingsQuery, useRemoveLogo, useUpdateSettings, useUploadLogo } from "../api";

type Settings = { company_name: string; primary_color: string; timezone: string; ticket_reference_prefix: string };
type FieldName = keyof Settings;

const PREFIX = /^[A-Z]{2,5}$/;
const LOGO_TYPES = "image/png,image/webp,image/svg+xml";
const LOGO_MAX_BYTES = 1024 * 1024;

const number = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 2 });

function timezones(): string[] {
  try {
    return Intl.supportedValuesOf("timeZone");
  } catch {
    return ["UTC", "Africa/Kinshasa", "Africa/Lubumbashi"];
  }
}

function IdentityForm({ initial, editable }: { initial: Settings; editable: boolean }) {
  const router = useRouter();
  const update = useUpdateSettings();
  const [values, setValues] = useState<Settings>(initial);
  const [errors, setErrors] = useState<Partial<Record<FieldName, string>>>({});
  const zones = useMemo(() => timezones(), []);

  const set = (field: FieldName, value: string) => {
    setValues((current) => ({ ...current, [field]: value }));
    setErrors((current) => ({ ...current, [field]: undefined }));
  };

  const validColor = isHexColor(values.primary_color);
  const ratio = validColor ? contrastRatio("#FFFFFF", values.primary_color) : null;
  const readable = ratio !== null && ratio >= AA_NORMAL_TEXT;
  const dirty = (Object.keys(values) as FieldName[]).filter((field) => values[field] !== initial[field]);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const local: Partial<Record<FieldName, string>> = {};
    if (values.company_name.trim().length < 2) local.company_name = "Deux caractères au moins.";
    if (!readable) local.primary_color = "Contraste insuffisant avec du texte blanc (4,5:1 minimum).";
    if (!PREFIX.test(values.ticket_reference_prefix)) local.ticket_reference_prefix = "2 à 5 lettres majuscules.";
    if (Object.keys(local).length > 0) {
      setErrors(local);
      return;
    }

    try {
      await update.mutateAsync(Object.fromEntries(dirty.map((field) => [field, values[field].trim()])));
      toast.success("Paramètres enregistrés.");
      router.refresh();
    } catch (error) {
      if (isApiError(error) && Object.keys(error.fieldErrors).length > 0) {
        setErrors(
          Object.fromEntries(Object.entries(error.fieldErrors).map(([field, messages]) => [field, messages[0]])),
        );
      } else {
        toast.error(isApiError(error) ? error.message : "Une erreur inattendue est survenue.");
      }
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Identité et fonctionnement</CardTitle>
        <CardDescription>
          Nom affiché, couleur de l&apos;interface, fuseau des dates et préfixe des tickets.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form id="settings-form" onSubmit={submit} noValidate>
          <fieldset disabled={!editable} className="contents">
            <FieldGroup>
              <Field data-invalid={errors.company_name ? true : undefined}>
                <FieldLabel htmlFor="settings-name">Nom de l&apos;entreprise</FieldLabel>
                <Input
                  id="settings-name"
                  maxLength={120}
                  value={values.company_name}
                  aria-invalid={errors.company_name ? true : undefined}
                  onChange={(event) => set("company_name", event.target.value)}
                />
                <FieldError>{errors.company_name}</FieldError>
              </Field>

              <Field data-invalid={errors.primary_color ? true : undefined}>
                <FieldLabel htmlFor="settings-color">Couleur principale</FieldLabel>
                <div className="flex flex-wrap items-center gap-3">
                  {/* Le sélecteur natif affiche lui-même la couleur : aucun style en ligne (CSP stricte). */}
                  <input
                    type="color"
                    aria-label="Choisir la couleur"
                    className="h-9 w-12 cursor-pointer rounded-md border bg-transparent p-1"
                    value={validColor ? values.primary_color.toLowerCase() : "#1d4ed8"}
                    onChange={(event) => set("primary_color", event.target.value.toUpperCase())}
                  />
                  <Input
                    id="settings-color"
                    className="w-32 font-mono uppercase"
                    maxLength={7}
                    value={values.primary_color}
                    aria-invalid={errors.primary_color ? true : undefined}
                    onChange={(event) => set("primary_color", event.target.value.toUpperCase())}
                  />
                  {ratio !== null && (
                    <span
                      className={cn(
                        "flex items-center gap-1.5 text-sm",
                        readable ? "text-success" : "text-destructive",
                      )}
                    >
                      {readable ? (
                        <CheckIcon className="size-4" aria-hidden />
                      ) : (
                        <TriangleAlertIcon className="size-4" aria-hidden />
                      )}
                      Contraste {number.format(ratio)}:1 {readable ? "— lisible (AA)" : "— illisible"}
                    </span>
                  )}
                </div>
                <FieldDescription>
                  Le texte blanc doit rester lisible sur cette couleur (WCAG AA, 4,5:1).
                </FieldDescription>
                <FieldError>{errors.primary_color}</FieldError>
              </Field>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={errors.timezone ? true : undefined}>
                  <FieldLabel htmlFor="settings-timezone">Fuseau horaire</FieldLabel>
                  <Select
                    value={values.timezone}
                    onValueChange={(value) => set("timezone", value)}
                    disabled={!editable}
                  >
                    <SelectTrigger id="settings-timezone" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {zones.map((zone) => (
                        <SelectItem key={zone} value={zone}>
                          {zone.replaceAll("_", " ")}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <FieldDescription>Dates des exports et des rapports.</FieldDescription>
                  <FieldError>{errors.timezone}</FieldError>
                </Field>

                <Field data-invalid={errors.ticket_reference_prefix ? true : undefined}>
                  <FieldLabel htmlFor="settings-prefix">Préfixe des tickets</FieldLabel>
                  <Input
                    id="settings-prefix"
                    className="font-mono uppercase"
                    maxLength={5}
                    value={values.ticket_reference_prefix}
                    aria-invalid={errors.ticket_reference_prefix ? true : undefined}
                    onChange={(event) => set("ticket_reference_prefix", event.target.value.toUpperCase())}
                  />
                  <FieldDescription>
                    Exemple : <span className="font-mono">{values.ticket_reference_prefix || "PRC"}-2026-000042</span>{" "}
                    (nouveaux tickets uniquement).
                  </FieldDescription>
                  <FieldError>{errors.ticket_reference_prefix}</FieldError>
                </Field>
              </div>
            </FieldGroup>
          </fieldset>
        </form>
      </CardContent>
      {editable && (
        <CardFooter className="justify-end gap-2">
          {dirty.length > 0 && (
            <Button variant="ghost" onClick={() => setValues(initial)}>
              Annuler
            </Button>
          )}
          <Button type="submit" form="settings-form" disabled={dirty.length === 0 || update.isPending}>
            {update.isPending && <Spinner data-icon="inline-start" />}
            Enregistrer
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}

function LogoCard({ logoUrl, editable }: { logoUrl: string | null; editable: boolean }) {
  const router = useRouter();
  const upload = useUploadLogo();
  const remove = useRemoveLogo();
  const picker = useRef<HTMLInputElement>(null);

  const onFile = async (file: File | undefined) => {
    if (picker.current) picker.current.value = "";
    if (!file) return;
    if (file.size > LOGO_MAX_BYTES) {
      toast.error("Le logo dépasse 1 Mo.");
      return;
    }

    try {
      await upload.mutateAsync(file);
      toast.success("Logo mis à jour.");
      router.refresh();
    } catch (error) {
      toast.error(isApiError(error) ? (error.firstFieldError("logo") ?? error.message) : "Envoi impossible.");
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Logo</CardTitle>
        <CardDescription>
          PNG, WebP ou SVG, 1 Mo au plus. Le contenu est vérifié et les SVG sont assainis.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-wrap items-center gap-6">
        <div className="flex size-24 items-center justify-center rounded-lg border bg-muted/40 p-3">
          {logoUrl ? (
            // eslint-disable-next-line @next/next/no-img-element -- image servie par l'API (domaine externe, taille fixe)
            <img src={logoUrl} alt="Logo actuel" className="max-h-full max-w-full object-contain" />
          ) : (
            <ImageIcon className="size-8 text-muted-foreground" aria-label="Aucun logo" />
          )}
        </div>
        {editable && (
          <div className="flex flex-wrap gap-2">
            <input
              ref={picker}
              type="file"
              accept={LOGO_TYPES}
              className="sr-only"
              tabIndex={-1}
              aria-hidden
              onChange={(event) => void onFile(event.target.files?.[0])}
            />
            <Button variant="outline" disabled={upload.isPending} onClick={() => picker.current?.click()}>
              {upload.isPending ? <Spinner data-icon="inline-start" /> : <UploadIcon data-icon="inline-start" />}
              {logoUrl ? "Remplacer" : "Ajouter un logo"}
            </Button>
            {logoUrl && (
              <Button
                variant="ghost"
                className="text-destructive hover:text-destructive"
                disabled={remove.isPending}
                onClick={() =>
                  remove.mutate(undefined, {
                    onSuccess: () => {
                      toast.success("Logo retiré.");
                      router.refresh();
                    },
                    onError: (error) => toast.error(isApiError(error) ? error.message : "Suppression impossible."),
                  })
                }
              >
                <Trash2Icon data-icon="inline-start" />
                Retirer
              </Button>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}

/** Paramètres de l'entreprise (US-0.9). Lecture : settings.view ; modification : settings.manage. */
export function SettingsPage() {
  const { data: actor } = useQuery(meQuery);
  const settings = useQuery(settingsQuery);
  const editable = can(actor, "settings.manage");

  return (
    <div className="mx-auto grid max-w-3xl gap-6">
      <PageHeader
        title="Paramètres"
        description={
          editable
            ? "Personnalisez l'instance pour votre entreprise. Chaque modification est tracée."
            : "Consultation seule."
        }
      />
      {settings.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{settings.error.message}</AlertDescription>
        </Alert>
      ) : !settings.data ? (
        <Skeleton className="h-96 w-full" />
      ) : (
        <>
          <IdentityForm
            key={JSON.stringify(settings.data)}
            initial={{
              company_name: settings.data.company_name,
              primary_color: settings.data.primary_color,
              timezone: settings.data.timezone,
              ticket_reference_prefix: settings.data.ticket_reference_prefix,
            }}
            editable={editable}
          />
          <LogoCard logoUrl={settings.data.logo_url} editable={editable} />
          <SlaSettingsCard
            key={`sla-${JSON.stringify([settings.data.business_hours, settings.data.holidays, settings.data.sla_targets])}`}
            settings={settings.data}
            editable={editable}
          />
          <LanguagesCard
            key={`languages-${JSON.stringify(settings.data.customer_languages)}`}
            languages={settings.data.customer_languages}
            editable={editable}
          />
        </>
      )}
    </div>
  );
}
