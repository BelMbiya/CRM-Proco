import type { Metadata } from "next";

import { CampaignDetail } from "@/features/campaigns/components/campaign-detail";

export const metadata: Metadata = { title: "Campagne" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return <CampaignDetail id={id} />;
}
