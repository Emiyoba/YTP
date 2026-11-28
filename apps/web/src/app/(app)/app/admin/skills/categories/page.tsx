import type { Metadata } from "next";
import { Suspense } from "react";

import { CategoryManager } from "@/components/app/catalogue-admin";
import { CatalogueNav } from "@/components/app/catalogue-nav";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { CatalogueCategory } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Skill categories" };

export default function CatalogueCategoriesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/skills/categories">
        {(user) => (hasPermission(user, "skills.catalogue.manage") ? <Categories /> : <AccessDenied what="the skills catalogue" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Categories() {
  const categories = await adminGet<{ data: CatalogueCategory[] }>("/admin/skill-categories");
  if (categories.status === "forbidden") return <AccessDenied what="the skills catalogue" />;

  return (
    <>
      <WorkspaceHeading title="Skill categories" intro="The 13 categories approved by IAZ (D-072). Categories are retired, never deleted." />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <CatalogueNav current="/app/admin/skills/categories" />
        {categories.status !== "ok" ? (
          <FormMessage tone="error">Categories could not be loaded.</FormMessage>
        ) : (
          <CategoryManager categories={categories.data.data} />
        )}
      </div>
    </>
  );
}
