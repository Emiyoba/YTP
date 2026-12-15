import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { AdminCategories } from "@/components/learning/admin-categories";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { LearningCategory } from "@/lib/learning";

export const metadata: Metadata = { title: "Course categories" };

/** Course categories (M8.2, Z7): staff holding `learning.providers.manage`. */
export default function LearningCategoriesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/categories">
        {(user) => (hasPermission(user, "learning.providers.manage") ? <Categories /> : <AccessDenied what="course categories" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Categories() {
  const result = await adminGet<{ data: LearningCategory[] }>("/admin/learning/categories");
  if (result.status === "forbidden") return <AccessDenied what="course categories" />;
  return (
    <>
      <WorkspaceHeading
        title="Course categories"
        intro="Providers choose one of these for each course. Switching a category off stops it being offered for new courses; courses already in it keep it."
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <AdminCategories initial={result.data.data} /> : <FormMessage tone="error">The categories could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
