import type { Metadata } from "next";

import { CallDesk } from "@/features/campaigns/components/call-desk";

export const metadata: Metadata = { title: "Poste d'appel" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return <CallDesk campaignId={id} />;
}
