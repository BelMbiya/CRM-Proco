import type { Metadata } from "next";

import { RolesPage } from "@/features/roles/components/roles-page";

export const metadata: Metadata = { title: "Rôles et permissions" };

export default function Page() {
  return <RolesPage />;
}
