"use client";

import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import {
  AlarmClockIcon,
  BellIcon,
  CheckCheckIcon,
  MessageSquareIcon,
  RotateCcwIcon,
  SirenIcon,
  UserCheckIcon,
  type LucideIcon,
} from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Skeleton } from "@/components/ui/skeleton";
import { Spinner } from "@/components/ui/spinner";
import { formatRelative } from "@/lib/format/date";
import { cn } from "@/lib/utils";

import { notificationsQuery, unreadCountQuery, useMarkAllNotificationsRead, useMarkNotificationRead } from "../api";

const KIND: Record<string, { icon: LucideIcon; tone: string }> = {
  assigned: { icon: UserCheckIcon, tone: "text-primary" },
  commented: { icon: MessageSquareIcon, tone: "text-muted-foreground" },
  reopened: { icon: RotateCcwIcon, tone: "text-warning" },
  sla_warning: { icon: AlarmClockIcon, tone: "text-warning" },
  sla_breach: { icon: SirenIcon, tone: "text-destructive" },
};

/**
 * Cloche des notifications (US-2.3) : pastille du nombre de non lues, liste au clic.
 * Ouvrir une notification la marque comme lue et mène au ticket.
 */
export function NotificationBell() {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const unread = useQuery(unreadCountQuery);
  const list = useInfiniteQuery({ ...notificationsQuery, enabled: open });
  const markRead = useMarkNotificationRead();
  const markAll = useMarkAllNotificationsRead();

  const count = unread.data?.count ?? 0;
  const items = list.data?.pages.flatMap((page) => page.data) ?? [];

  return (
    <DropdownMenu open={open} onOpenChange={setOpen}>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="icon"
          className="relative"
          aria-label={count > 0 ? `Notifications : ${count} non lue${count > 1 ? "s" : ""}` : "Notifications"}
        >
          <BellIcon />
          {count > 0 && (
            <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-white tabular-nums">
              {count > 99 ? "99+" : count}
            </span>
          )}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-96 p-0">
        <div className="flex items-center justify-between px-3 py-2">
          <DropdownMenuLabel className="p-0 text-sm">Notifications</DropdownMenuLabel>
          {count > 0 && (
            <Button
              variant="ghost"
              size="sm"
              className="h-7"
              disabled={markAll.isPending}
              onClick={() => markAll.mutate()}
            >
              <CheckCheckIcon data-icon="inline-start" />
              Tout marquer comme lu
            </Button>
          )}
        </div>
        <DropdownMenuSeparator className="m-0" />
        <div className="max-h-[26rem] overflow-y-auto">
          {list.isPending ? (
            <div className="grid gap-2 p-3">
              {Array.from({ length: 3 }, (_, index) => (
                <Skeleton key={index} className="h-12 w-full" />
              ))}
            </div>
          ) : items.length === 0 ? (
            <p className="px-3 py-8 text-center text-sm text-muted-foreground">
              Aucune notification pour l&apos;instant.
            </p>
          ) : (
            items.map((notification) => {
              const { icon: Icon, tone } = KIND[notification.kind] ?? { icon: BellIcon, tone: "text-muted-foreground" };

              return (
                <DropdownMenuItem
                  key={notification.id}
                  className="items-start gap-3 rounded-none px-3 py-2.5"
                  onSelect={() => {
                    if (!notification.read_at) markRead.mutate(notification.id);
                    if (notification.ticket) router.push(`/tickets/${notification.ticket.id}`);
                  }}
                >
                  <Icon className={cn("mt-0.5 size-4 shrink-0", tone)} aria-hidden />
                  <span className="grid min-w-0 flex-1 gap-0.5">
                    <span className={cn("text-sm leading-snug", !notification.read_at && "font-medium")}>
                      {notification.message}
                    </span>
                    {notification.ticket && (
                      <span className="truncate text-xs text-muted-foreground">{notification.ticket.subject}</span>
                    )}
                    {notification.created_at && (
                      <time dateTime={notification.created_at} className="text-xs text-muted-foreground">
                        {formatRelative(notification.created_at)}
                      </time>
                    )}
                  </span>
                  {!notification.read_at && (
                    <span aria-label="Non lue" className="mt-1.5 size-2 shrink-0 rounded-full bg-primary" />
                  )}
                </DropdownMenuItem>
              );
            })
          )}
        </div>
        {list.hasNextPage && (
          <>
            <DropdownMenuSeparator className="m-0" />
            <Button
              variant="ghost"
              className="w-full rounded-none"
              disabled={list.isFetchingNextPage}
              onClick={(event) => {
                event.preventDefault();
                void list.fetchNextPage();
              }}
            >
              {list.isFetchingNextPage && <Spinner data-icon="inline-start" />}
              Plus anciennes
            </Button>
          </>
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
