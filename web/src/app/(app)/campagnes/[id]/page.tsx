import type { Metadata } from "next";
import { Suspense } from "react";

import { CampaignDetail } from "@/features/campaigns/components/campaign-detail";

export const metadata: Metadata = { title: "Campagne" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  // Les filtres des résultats sont lus dans l'URL (useSearchParams) : frontière Suspense requise.
  return (
    <Suspense>
      <CampaignDetail id={id} />
    </Suspense>
  );
}
