"use client";

import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components, operations } from "@/lib/api/schema";

import { type StatsFilters, toStatsQuery } from "./stats";

import type { Definition } from "./definition";

export type QuestionnaireSummary = components["schemas"]["QuestionnaireResource"];
export type QuestionnaireVersion = components["schemas"]["QuestionnaireVersionResource"];
export type Campaign = components["schemas"]["CampaignResource"];
export type CampaignStatus = "draft" | "active" | "paused" | "completed" | "archived";

/** Clés de cache centralisées (Repository front) : invalidations ciblées après chaque écriture. */
export const campaignKeys = {
  questionnaires: ["questionnaires"] as const,
  questionnaire: (id: string) => ["questionnaires", id] as const,
  campaigns: ["campaigns"] as const,
  campaignList: (status: CampaignStatus | null) => ["campaigns", "list", status] as const,
  campaign: (id: string) => ["campaigns", id] as const,
};

// --- Questionnaires --------------------------------------------------------------------------

export const questionnairesQuery = queryOptions({
  queryKey: campaignKeys.questionnaires,
  queryFn: async () => (await unwrap(api.GET("/questionnaires"))).data,
});

export const questionnaireQuery = (id: string) =>
  queryOptions({
    queryKey: campaignKeys.questionnaire(id),
    queryFn: async () =>
      (await unwrap(api.GET("/questionnaires/{questionnaire}", { params: { path: { questionnaire: id } } }))).data,
  });

/** Une version précise (celle, figée, d'une campagne) : immuable une fois publiée → jamais périmée. */
export const questionnaireVersionQuery = (id: string, number: number) =>
  queryOptions({
    queryKey: [...campaignKeys.questionnaire(id), "version", number] as const,
    queryFn: async () =>
      (
        await unwrap(
          api.GET("/questionnaires/{questionnaire}/versions/{number}", {
            params: { path: { questionnaire: id, number } },
          }),
        )
      ).data,
    staleTime: Number.POSITIVE_INFINITY,
  });

/** Toute écriture renvoie le questionnaire à jour : on remplace le cache sans relecture. */
function useQuestionnaireWriter<TVariables>(
  id: string,
  write: (variables: TVariables) => Promise<QuestionnaireSummary>,
) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: write,
    onSuccess: (questionnaire) => {
      queryClient.setQueryData(campaignKeys.questionnaire(id), questionnaire);
      void queryClient.invalidateQueries({ queryKey: campaignKeys.questionnaires, exact: true });
    },
  });
}

export function useCreateQuestionnaire() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: { name: string; description: string | null }) =>
      (await unwrap(api.POST("/questionnaires", { body: payload }))).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: campaignKeys.questionnaires, exact: true }),
  });
}

export function useUpdateQuestionnaire(id: string) {
  return useQuestionnaireWriter(
    id,
    async (payload: { name?: string; description?: string | null; archived?: boolean }) =>
      (
        await unwrap(
          api.PATCH("/questionnaires/{questionnaire}", { params: { path: { questionnaire: id } }, body: payload }),
        )
      ).data,
  );
}

export function useSaveDraft(id: string) {
  return useQuestionnaireWriter(
    id,
    async ({ definition, lockVersion }: { definition: Definition; lockVersion: number }) =>
      (
        await unwrap(
          api.PUT("/questionnaires/{questionnaire}/draft", {
            params: { path: { questionnaire: id } },
            body: { definition, lock_version: lockVersion },
          }),
        )
      ).data,
  );
}

export function usePublishDraft(id: string) {
  return useQuestionnaireWriter(
    id,
    async (lockVersion: number) =>
      (
        await unwrap(
          api.POST("/questionnaires/{questionnaire}/publish", {
            params: { path: { questionnaire: id } },
            body: { lock_version: lockVersion },
          }),
        )
      ).data,
  );
}

export function useNewDraft(id: string) {
  return useQuestionnaireWriter(
    id,
    async () =>
      (await unwrap(api.POST("/questionnaires/{questionnaire}/draft", { params: { path: { questionnaire: id } } })))
        .data,
  );
}

export function useDiscardDraft(id: string) {
  return useQuestionnaireWriter(
    id,
    async () =>
      (await unwrap(api.DELETE("/questionnaires/{questionnaire}/draft", { params: { path: { questionnaire: id } } })))
        .data,
  );
}

// --- Campagnes -------------------------------------------------------------------------------

export const campaignsQuery = (status: CampaignStatus | null) =>
  queryOptions({
    queryKey: campaignKeys.campaignList(status),
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns", { params: { query: status ? { "filter[status]": status } : {} } }))).data,
  });

export const campaignQuery = (id: string) =>
  queryOptions({
    queryKey: campaignKeys.campaign(id),
    queryFn: async () => (await unwrap(api.GET("/campaigns/{campaign}", { params: { path: { campaign: id } } }))).data,
  });

/** Corps exacts du contrat OpenAPI (création : nom obligatoire ; modification : `version` obligatoire). */
export type CreateCampaignBody = Omit<
  operations["campaigns.store"]["requestBody"]["content"]["application/json"],
  "status" | "version"
>;
export type UpdateCampaignBody = Omit<
  operations["campaigns.update"]["requestBody"]["content"]["application/json"],
  "status"
>;

function useCampaignWriter<TVariables>(write: (variables: TVariables) => Promise<Campaign>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: write,
    onSuccess: (campaign) => {
      queryClient.setQueryData(campaignKeys.campaign(campaign.id), campaign);
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaigns, "list"] });
    },
  });
}

export function useCreateCampaign() {
  return useCampaignWriter(
    async (payload: CreateCampaignBody) => (await unwrap(api.POST("/campaigns", { body: payload }))).data,
  );
}

export function useUpdateCampaign(id: string) {
  return useCampaignWriter(
    async (payload: UpdateCampaignBody) =>
      (await unwrap(api.PATCH("/campaigns/{campaign}", { params: { path: { campaign: id } }, body: payload }))).data,
  );
}

export function useCampaignTransition(id: string) {
  return useCampaignWriter(
    async ({ transition, version }: { transition: string; version: number }) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/transitions", {
            params: { path: { campaign: id } },
            body: { transition: transition as "activate", version },
          }),
        )
      ).data,
  );
}

export function useDeleteCampaign() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: string) => unwrap(api.DELETE("/campaigns/{campaign}", { params: { path: { campaign: id } } })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: campaignKeys.campaigns }),
  });
}

// --- Liste d'appels (US-3.4) -----------------------------------------------------------------

export type ContactImport = components["schemas"]["ContactImportResource"];
export type CampaignContact = components["schemas"]["CampaignContactResource"];
export type CampaignProgress =
  operations["campaigns.progress"]["responses"][200]["content"]["application/json"]["data"];

export const campaignProgressQuery = (id: string) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(id), "progress"] as const,
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns/{campaign}/progress", { params: { path: { campaign: id } } }))).data,
    refetchInterval: 30_000,
  });

/** Suivi d'un import : relu toutes les 2 s tant qu'il n'est pas terminé. */
export const contactImportQuery = (campaignId: string, importId: string) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "imports", importId] as const,
    queryFn: async () =>
      (
        await unwrap(
          api.GET("/campaigns/{campaign}/contact-imports/{import}", {
            params: { path: { campaign: campaignId, import: importId } },
          }),
        )
      ).data,
    refetchInterval: (query) =>
      query.state.data?.status === "done" || query.state.data?.status === "failed" ? false : 2_000,
  });

/** Attribution des numéros importés (US-B3, B4) : aucun agent, un agent, ou répartition. */
export type ImportAssignment = { mode: "none" } | { mode: "agent" | "distribute"; agents: string[] };

export function useImportContacts(campaignId: string) {
  return useMutation({
    mutationFn: async ({ file, assignment }: { file: File; assignment: ImportAssignment }) => {
      const form = new FormData();
      form.append("file", file);
      form.append("assignment_mode", assignment.mode);
      if (assignment.mode !== "none") assignment.agents.forEach((agent) => form.append("agents[]", agent));

      return (
        await unwrap(
          api.POST("/campaigns/{campaign}/contact-imports", {
            params: { path: { campaign: campaignId } },
            // Envoi multipart : le corps typé du contrat est remplacé par le FormData.
            body: form as unknown as components["schemas"]["ImportContactsRequest"],
            bodySerializer: (body) => body as unknown as FormData,
          }),
        )
      ).data;
    },
  });
}

export function useAddContact(campaignId: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: { phone: string; name: string | null }) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/contacts", { params: { path: { campaign: campaignId } }, body: payload }),
        )
      ).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "progress"] }),
  });
}

// --- Bases d'appel par agent (US-B1 à B4) -----------------------------------------------------

export type AgentBases =
  operations["campaigns.assignments.index"]["responses"][200]["content"]["application/json"]["data"];
export type AgentBase = AgentBases["agents"][number];
export type CampaignTeam = AgentBases["teams"][number];
export type DistributeMode = "equal" | "balance";
export type Allocation = { agent_id: string; name: string; count: number };
export type CustomerFilters = components["schemas"]["ImportCustomersRequest"]["filters"];
export type MyBase = operations["campaigns.calls.base"]["responses"][200]["content"]["application/json"]["data"];

const basesKey = (campaignId: string) => [...campaignKeys.campaign(campaignId), "bases"] as const;

/** Vue du pilotage : numéros non attribués et base de chaque agent. */
export const agentBasesQuery = (campaignId: string) =>
  queryOptions({
    queryKey: basesKey(campaignId),
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns/{campaign}/assignments", { params: { path: { campaign: campaignId } } }))).data,
    refetchInterval: 30_000,
  });

/** Compteurs de MA base (poste d'appel). */
export const myBaseQuery = (campaignId: string) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "my-base"] as const,
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns/{campaign}/calls/base", { params: { path: { campaign: campaignId } } }))).data,
  });

function useInvalidateBases(campaignId: string) {
  const queryClient = useQueryClient();

  return () => {
    void queryClient.invalidateQueries({ queryKey: basesKey(campaignId) });
    void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "progress"] });
  };
}

/** Répartir les numéros non attribués ; `dry_run` : aperçu sans effet. */
export function useDistribute(campaignId: string) {
  const invalidate = useInvalidateBases(campaignId);

  return useMutation({
    mutationFn: async (body: { agents: string[]; teams: string[]; mode: DistributeMode; dry_run: boolean }) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/assignments", { params: { path: { campaign: campaignId } }, body }),
        )
      ).data,
    onSuccess: (result) => {
      if (result.applied) invalidate();
    },
  });
}

/** Retirer la base restante d'un agent (ses numéros redeviennent non attribués). */
export function useReleaseBase(campaignId: string) {
  const invalidate = useInvalidateBases(campaignId);

  return useMutation({
    mutationFn: async (agentId: string) =>
      (
        await unwrap(
          api.DELETE("/campaigns/{campaign}/assignments/{agent}", {
            params: { path: { campaign: campaignId, agent: agentId } },
          }),
        )
      ).data,
    onSuccess: invalidate,
  });
}

/** Clients du CRM : aperçu (nombre de numéros) puis ajout en arrière-plan. */
export function useCustomerPreview(campaignId: string) {
  return useMutation({
    mutationFn: async (filters: CustomerFilters) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/customer-imports/preview", {
            params: { path: { campaign: campaignId } },
            body: { filters },
          }),
        )
      ).data,
  });
}

export function useImportCustomers(campaignId: string) {
  return useMutation({
    mutationFn: async ({ filters, assignment }: { filters: CustomerFilters; assignment: ImportAssignment }) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/customer-imports", {
            params: { path: { campaign: campaignId } },
            body: {
              filters,
              assignment_mode: assignment.mode,
              ...(assignment.mode === "none" ? {} : { agents: assignment.agents }),
            },
          }),
        )
      ).data,
  });
}

// --- Poste d'appel (US-3.5) ------------------------------------------------------------------

export type CallSession = NonNullable<
  operations["campaigns.calls.next"]["responses"][200]["content"]["application/json"]["data"]
>;
export type CallOutcome = components["schemas"]["CallOutcome"];
export type OutcomeBody = components["schemas"]["RecordCallOutcomeRequest"];

export const callbacksQuery = (campaignId: string) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "callbacks"] as const,
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns/{campaign}/calls/callbacks", { params: { path: { campaign: campaignId } } })))
        .data,
  });

export function useNextCall(campaignId: string) {
  return useMutation({
    mutationFn: async () =>
      unwrap(api.POST("/campaigns/{campaign}/calls/next", { params: { path: { campaign: campaignId } } })),
  });
}

/** Numéro saisi par l'agent (hors liste ou donné par le client) : ajouté au besoin et ouvert pour lui. */
export function useDialNumber(campaignId: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (body: { phone: string; name?: string | null }) =>
      (await unwrap(api.POST("/campaigns/{campaign}/calls/dial", { params: { path: { campaign: campaignId } }, body })))
        .data,
    // Le numéro composé rejoint la base de l'agent (US-B1).
    onSuccess: () => queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "my-base"] }),
  });
}

export function useFinishCall(campaignId: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ contactId, body }: { contactId: string; body: OutcomeBody }) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/calls/{contact}/outcome", {
            params: { path: { campaign: campaignId, contact: contactId } },
            body,
          }),
        )
      ).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "callbacks"] });
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "my-base"] });
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "progress"] });
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "calls"] });
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaign(campaignId), "report"] });
      void queryClient.invalidateQueries({ queryKey: [...campaignKeys.campaigns, "statistics"] });
    },
  });
}

export function useReleaseCall(campaignId: string) {
  return useMutation({
    mutationFn: (contactId: string) =>
      unwrap(
        api.POST("/campaigns/{campaign}/calls/{contact}/release", {
          params: { path: { campaign: campaignId, contact: contactId } },
        }),
      ),
  });
}

// --- Statistiques (US-3.10) ------------------------------------------------------------------

export const campaignStatsQuery = (filters: StatsFilters) =>
  queryOptions({
    queryKey: [...campaignKeys.campaigns, "statistics", filters] as const,
    queryFn: async () =>
      (await unwrap(api.GET("/campaigns/statistics", { params: { query: toStatsQuery(filters) } }))).data,
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
  });

// --- Résultats (US-3.6 à US-3.8) -------------------------------------------------------------

export type CallRow = components["schemas"]["CallAttemptResource"];
export type CallRecord = components["schemas"]["CallRecordResource"];
export type CampaignReportData =
  operations["campaigns.report"]["responses"][200]["content"]["application/json"]["data"];
export type CampaignExportStatus = components["schemas"]["CampaignExportResource"];

export type ResultFilters = { from?: string; to?: string; agent?: string; outcome?: CallOutcome };

/** Tailles de page admises par l'API. */
export const CALLS_PAGE_SIZES = [10, 20, 50] as const;
export type CallsPage = { cursor: string | null; perPage: (typeof CALLS_PAGE_SIZES)[number] };

/** Une page d'appels (pagination par curseur, total inclus) ; la précédente reste affichée pendant la lecture. */
export const campaignCallsQuery = (campaignId: string, filters: ResultFilters, page: CallsPage) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "calls", filters, page] as const,
    queryFn: () =>
      unwrap(
        api.GET("/campaigns/{campaign}/calls", {
          params: {
            path: { campaign: campaignId },
            query: {
              ...filters,
              per_page: String(page.perPage) as "10" | "20" | "50",
              ...(page.cursor && { cursor: page.cursor }),
            },
          },
        }),
      ),
    placeholderData: keepPreviousData,
  });

export const campaignReportQuery = (campaignId: string, filters: ResultFilters) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "report", filters] as const,
    queryFn: async () =>
      (
        await unwrap(
          api.GET("/campaigns/{campaign}/report", { params: { path: { campaign: campaignId }, query: filters } }),
        )
      ).data,
  });

export function useRequestCampaignExport(campaignId: string) {
  return useMutation({
    mutationFn: async (filters: ResultFilters) =>
      (
        await unwrap(
          api.POST("/campaigns/{campaign}/exports", { params: { path: { campaign: campaignId } }, body: filters }),
        )
      ).data,
  });
}

/** Suivi d'un export : relu toutes les 2 s jusqu'à « prêt » ou « échec ». */
export const campaignExportQuery = (campaignId: string, exportId: string) =>
  queryOptions({
    queryKey: [...campaignKeys.campaign(campaignId), "exports", exportId] as const,
    queryFn: async () =>
      (
        await unwrap(
          api.GET("/campaigns/{campaign}/exports/{export}", {
            params: { path: { campaign: campaignId, export: exportId } },
          }),
        )
      ).data,
    refetchInterval: (query) =>
      query.state.data?.status === "ready" || query.state.data?.status === "failed" ? false : 2_000,
  });
