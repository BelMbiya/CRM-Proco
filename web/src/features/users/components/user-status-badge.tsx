import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";

import { type ManagedUser, STATUS_LABELS, userStatus } from "../model";

const STATUS_STYLES = {
  active: "bg-success/12 text-success",
  inactive: "bg-muted text-muted-foreground",
  invited: "bg-warning/15 text-warning-foreground dark:text-warning",
} as const;

export function UserStatusBadge({ user }: { user: Pick<ManagedUser, "is_active" | "invitation_pending"> }) {
  const status = userStatus(user);

  return (
    <Badge variant="secondary" className={cn("gap-1.5 font-medium", STATUS_STYLES[status])}>
      <span aria-hidden className="size-1.5 rounded-full bg-current" />
      {STATUS_LABELS[status]}
    </Badge>
  );
}
