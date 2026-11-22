import type { Metadata } from "next";
import { Suspense } from "react";

import { ActivityPage } from "@/features/activity/components/activity-page";

export const metadata: Metadata = { title: "Activité" };

export default function Page() {
  return (
    <Suspense>
      <ActivityPage />
    </Suspense>
  );
}
