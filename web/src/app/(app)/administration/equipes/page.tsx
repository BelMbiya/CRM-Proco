import type { Metadata } from "next";

import { TeamsPage } from "@/features/referential/components/teams-page";

export const metadata: Metadata = { title: "Équipes" };

export default function Page() {
  return <TeamsPage />;
}
