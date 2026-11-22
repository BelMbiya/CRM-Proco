"use client";

import { queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components, operations } from "@/lib/api/schema";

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
