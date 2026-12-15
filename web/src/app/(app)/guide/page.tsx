import type { Metadata } from "next";
import { Suspense } from "react";

import { GuidePage } from "@/features/guide/components/guide-page";

export const metadata: Metadata = { title: "Guides vidéo" };

export default function Page() {
  return (
    <Suspense>
      <GuidePage />
    </Suspense>
  );
}
