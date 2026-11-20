import type { Metadata } from "next";
import { Suspense } from "react";

import { NewTicketPage } from "@/features/tickets/components/new-ticket-page";

export const metadata: Metadata = { title: "Nouveau ticket" };

export default function Page() {
  return (
    <Suspense>
      <NewTicketPage />
    </Suspense>
  );
}
