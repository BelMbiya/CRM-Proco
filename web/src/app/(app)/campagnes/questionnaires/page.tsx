import type { Metadata } from "next";

import { QuestionnairesPage } from "@/features/campaigns/components/questionnaires-page";

export const metadata: Metadata = { title: "Questionnaires" };

export default function Page() {
  return <QuestionnairesPage />;
}
