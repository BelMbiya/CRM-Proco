import type { Metadata } from "next";

import { QuestionnaireBuilder } from "@/features/campaigns/components/questionnaire-builder";

export const metadata: Metadata = { title: "Concepteur de questionnaire" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return <QuestionnaireBuilder id={id} />;
}
