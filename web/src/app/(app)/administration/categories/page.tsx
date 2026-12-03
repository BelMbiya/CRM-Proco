import type { Metadata } from "next";

import { CategoriesPage } from "@/features/referential/components/categories-page";

export const metadata: Metadata = { title: "Catégories de plaintes" };

export default function Page() {
  return <CategoriesPage />;
}
