"use client";

import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";

import { api, unwrap } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

import { type CustomerFilters, toCustomerApiQuery } from "./filters";
import type { Customer } from "./model";

/**
 * Accès « clients » (Repository front). Clés hiérarchiques : invalider `customers.all`
 * rafraîchit listes et fiches.
 */
export const customerKeys = {
  all: ["customers"] as const,
  lists: () => [...customerKeys.all, "list"] as const,
  list: (filters: CustomerFilters) => [...customerKeys.lists(), filters] as const,
  detail: (id: string) => [...customerKeys.all, "detail", id] as const,
};

export const customersQuery = (filters: CustomerFilters) =>
  queryOptions({
    queryKey: customerKeys.list(filters),
    queryFn: () => unwrap(api.GET("/customers", { params: { query: toCustomerApiQuery(filters) } })),
    placeholderData: keepPreviousData,
  });

export const customerQuery = (id: string) =>
  queryOptions({
    queryKey: customerKeys.detail(id),
    queryFn: async () => (await unwrap(api.GET("/customers/{customer}", { params: { path: { customer: id } } }))).data,
  });

/**
 * Identification de l'appelant par son numéro. Mutation (POST) et non requête : le numéro,
 * donnée personnelle, ne doit apparaître ni dans l'URL ni dans une clé de cache persistante.
 */
export function useLookupCustomer() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (phone: string): Promise<Customer | null> =>
      (await unwrap(api.POST("/customers/lookup", { body: { phone } }))).data,
    onSuccess: (customer) => {
      if (customer) queryClient.setQueryData(customerKeys.detail(customer.id), customer);
    },
  });
}

type CreatePayload = components["schemas"]["StoreCustomerRequest"];
type UpdatePayload = components["schemas"]["UpdateCustomerRequest"];

export function useCreateCustomer() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: CreatePayload) => (await unwrap(api.POST("/customers", { body: payload }))).data,
    onSuccess: (customer) => {
      queryClient.setQueryData(customerKeys.detail(customer.id), customer);
      void queryClient.invalidateQueries({ queryKey: customerKeys.lists() });
    },
  });
}

export function useUpdateCustomer(id: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: UpdatePayload) =>
      (await unwrap(api.PATCH("/customers/{customer}", { params: { path: { customer: id } }, body: payload }))).data,
    onSuccess: (customer) => {
      queryClient.setQueryData(customerKeys.detail(id), customer);
      void queryClient.invalidateQueries({ queryKey: customerKeys.lists() });
    },
  });
}
