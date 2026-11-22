import type { Metadata } from "next";
import { Suspense } from "react";

import { AgentsActivityPage } from "@/features/activity/components/agents-activity-page";

export const metadata: Metadata = { title: "Activité par agent" };

export default function Page() {
  return (
    <Suspense>
      <AgentsActivityPage />
    </Suspense>
  );
}
