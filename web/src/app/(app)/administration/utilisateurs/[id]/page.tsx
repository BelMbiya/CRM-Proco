import type { Metadata } from "next";

import { UserDetail } from "@/features/users/components/user-detail";

export const metadata: Metadata = { title: "Utilisateur" };

export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;

  return <UserDetail id={id} />;
}
