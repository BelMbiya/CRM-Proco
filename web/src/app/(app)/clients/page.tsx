import type { Metadata } from "next";
import { Suspense } from "react";

import { CustomersPage } from "@/features/customers/components/customers-page";

export const metadata: Metadata = { title: "Clients" };

export default function Page() {
  return (
    <Suspense>
      <CustomersPage />
    </Suspense>
  );
}
