import { ChevronLeftIcon, ChevronRightIcon } from "lucide-react";

import { Button } from "@/components/ui/button";

const number = new Intl.NumberFormat("fr-FR");

/**
 * Pagination par numéro de page (écrans d'administration). Les files volumineuses
 * (tickets, audit) utilisent la pagination par curseur.
 */
export function PaginationBar({
  page,
  lastPage,
  from,
  to,
  total,
  onPage,
}: {
  page: number;
  lastPage: number;
  from: number | null;
  to: number | null;
  total: number;
  onPage: (page: number) => void;
}) {
  return (
    <nav aria-label="Pagination" className="flex items-center justify-between gap-4 text-muted-foreground">
      <p className="tabular">
        {total === 0
          ? "Aucun résultat"
          : `${number.format(from ?? 0)}–${number.format(to ?? 0)} sur ${number.format(total)}`}
      </p>
      <div className="flex items-center gap-1">
        <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
          <ChevronLeftIcon data-icon="inline-start" />
          Précédent
        </Button>
        <span className="tabular px-2">
          {page} / {Math.max(lastPage, 1)}
        </span>
        <Button variant="outline" size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>
          Suivant
          <ChevronRightIcon data-icon="inline-end" />
        </Button>
      </div>
    </nav>
  );
}
