import type { Metadata } from "next";
import { Suspense } from "react";

import { CustomerDetail } from "@/features/customers/components/customer-detail";

export const metadata: Metadata = { title: "Fiche client" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return (
    <Suspense>
      <CustomerDetail id={id} />
    </Suspense>
  );
}
