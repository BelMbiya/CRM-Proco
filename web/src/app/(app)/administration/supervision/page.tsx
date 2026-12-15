import type { Metadata } from "next";
import { Suspense } from "react";

import { SystemHealthPage } from "@/features/system/components/system-health-page";

export const metadata: Metadata = { title: "Supervision" };

export default function Page() {
  return (
    <Suspense>
      <SystemHealthPage />
    </Suspense>
  );
}
