import type { Metadata } from "next";
import { Suspense } from "react";

import { CampaignStatsPage } from "@/features/campaigns/components/campaign-stats-page";

export const metadata: Metadata = { title: "Statistiques des campagnes" };

export default function Page() {
  return (
    <Suspense>
      <CampaignStatsPage />
    </Suspense>
  );
}
