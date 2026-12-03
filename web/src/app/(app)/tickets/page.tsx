import type { Metadata } from "next";
import { Suspense } from "react";

import { TicketsPage } from "@/features/tickets/components/tickets-page";

export const metadata: Metadata = { title: "Tickets" };

export default function Page() {
  return (
    <Suspense>
      <TicketsPage />
    </Suspense>
  );
}
