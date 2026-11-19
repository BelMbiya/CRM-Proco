"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertCircleIcon, RotateCwIcon } from "lucide-react";

import { PaginationBar } from "@/components/data/pagination-bar";
import { PageHeader } from "@/components/layout/page-header";
import { Alert, AlertAction, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { meQuery } from "@/features/auth/api";
import { can } from "@/lib/auth/permissions";

import { usersQuery } from "../api";
import { useUserFilters } from "../hooks/use-user-filters";

import { InviteUserDialog } from "./invite-user-dialog";
import { UsersTable } from "./users-table";
import { UsersToolbar } from "./users-toolbar";

/** Conteneur : relie l'URL (filtres), le cache (TanStack Query) et les composants d'affichage. */
export function UsersPage() {
  const { data: actor } = useQuery(meQuery);
  const [filters, setFilters] = useUserFilters();
  const users = useQuery(usersQuery(filters));

  return (
    <div className="mx-auto grid max-w-6xl gap-6">
      <PageHeader
        title="Utilisateurs"
        description="Comptes des collaborateurs, rôles et accès."
        actions={actor && can(actor, "users.create") && <InviteUserDialog actor={actor} />}
      />

      <UsersToolbar filters={filters} onChange={setFilters} />

      {users.isError ? (
        <Alert variant="destructive">
          <AlertCircleIcon />
          <AlertDescription>{users.error.message}</AlertDescription>
          <AlertAction>
            <Button variant="outline" size="sm" onClick={() => void users.refetch()}>
              <RotateCwIcon data-icon="inline-start" />
              Réessayer
            </Button>
          </AlertAction>
        </Alert>
      ) : (
        <>
          <UsersTable
            users={users.data?.data}
            filters={filters}
            loading={users.isFetching}
            onSort={(sort) => setFilters({ sort })}
          />
          {users.data && (
            <PaginationBar
              page={users.data.meta.current_page}
              lastPage={users.data.meta.last_page}
              from={users.data.meta.from}
              to={users.data.meta.to}
              total={users.data.meta.total}
              onPage={(page) => setFilters({ page })}
            />
          )}
        </>
      )}
    </div>
  );
}
