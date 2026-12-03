import type { Metadata } from "next";

import { AccountSecurityPage } from "@/features/account/components/account-security-page";

export const metadata: Metadata = { title: "Sécurité du compte" };

export default function Page() {
  return <AccountSecurityPage />;
}
