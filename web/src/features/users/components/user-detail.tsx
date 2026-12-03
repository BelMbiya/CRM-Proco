"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeftIcon, SearchXIcon } from "lucide-react";
import Link from "next/link";

import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty";
import { Skeleton } from "@/components/ui/skeleton";
import { meQuery } from "@/features/auth/api";
import { isApiError } from "@/lib/api/errors";
import { can } from "@/lib/auth/permissions";
import { initials } from "@/lib/format/initials";

import { userQuery } from "../api";
import { assignableRoles, outranksOrEquals, roleName } from "../model";

import { UserAccessCard } from "./user-access-card";
import { UserActivity } from "./user-activity";
import { UserProfileForm } from "./user-profile-form";
import { UserStatusBadge } from "./user-status-badge";

function BackLink() {
  return (
    <Button asChild variant="ghost" size="sm" className="-ml-2 w-fit text-muted-foreground">
      <Link href="/administration/utilisateurs">
        <ArrowLeftIcon data-icon="inline-start" />
        Utilisateurs
      </Link>
    </Button>
  );
}

export function UserDetail({ id }: { id: string }) {
  const { data: actor } = useQuery(meQuery);
  const user = useQuery(userQuery(id));

  if (user.isError && isApiError(user.error) && user.error.status === 404) {
    return (
      <div className="mx-auto grid max-w-4xl gap-6">
        <BackLink />
        <Empty className="border">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <SearchXIcon />
            </EmptyMedia>
            <EmptyTitle>Utilisateur introuvable</EmptyTitle>
            <EmptyDescription>Ce compte n&apos;existe pas ou le lien est incorrect.</EmptyDescription>
          </EmptyHeader>
          <EmptyContent>
            <Button asChild variant="outline">
              <Link href="/administration/utilisateurs">Retour à la liste</Link>
            </Button>
          </EmptyContent>
        </Empty>
      </div>
    );
  }

  if (!user.data || !actor) {
    return (
      <div className="mx-auto grid max-w-4xl gap-6">
        <BackLink />
        <Skeleton className="h-16 w-80" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  const target = user.data;
  const isSelf = target.id === actor.id;
  const manageable = outranksOrEquals(actor, target);

  return (
    <div className="mx-auto grid max-w-4xl gap-6">
      <BackLink />

      <header className="flex flex-wrap items-center gap-4">
        <Avatar className="size-14">
          <AvatarFallback className="text-base">{initials(target.name)}</AvatarFallback>
        </Avatar>
        <div className="grid gap-1">
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-2xl font-semibold tracking-tight">{target.name}</h1>
            <UserStatusBadge user={target} />
          </div>
          <p className="text-muted-foreground">
            {roleName(target.roles[0])} · <span className="font-mono text-xs">@{target.username}</span>
          </p>
        </div>
      </header>

      <UserProfileForm
        user={target}
        canEdit={can(actor, "users.update") && manageable}
        canChangeRole={!isSelf}
        assignable={assignableRoles(actor)}
      />

      <UserAccessCard
        user={target}
        canDeactivate={can(actor, "users.deactivate") && manageable && !isSelf}
        canResend={can(actor, "users.create") && manageable}
        canRevokeSessions={can(actor, "users.sessions-revoke") && manageable && !isSelf}
        canResetPassword={can(actor, "users.update") && manageable && !isSelf}
      />

      {can(actor, "audit.view") && <UserActivity userId={target.id} />}
    </div>
  );
}
