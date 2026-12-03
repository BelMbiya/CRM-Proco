import type { Metadata } from "next";
import { Suspense } from "react";

import { UsersPage } from "@/features/users/components/users-page";

export const metadata: Metadata = { title: "Utilisateurs" };

export default function Page() {
  return (
    <Suspense>
      <UsersPage />
    </Suspense>
  );
}
