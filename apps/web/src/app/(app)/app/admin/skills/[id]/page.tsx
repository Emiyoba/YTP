import type { Metadata } from "next";
import { Suspense } from "react";

import { SkillEditor } from "@/components/app/catalogue-admin";
import { CatalogueNav } from "@/components/app/catalogue-nav";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { CatalogueCategory, CatalogueSkill } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Edit skill" };

export default function CatalogueSkillPage({ params }: PageProps<"/app/admin/skills/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/skills">
        {(user) => (hasPermission(user, "skills.catalogue.manage") ? <Editor params={params} /> : <AccessDenied what="the skills catalogue" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Editor({ params }: { params: PageProps<"/app/admin/skills/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) return <FormMessage tone="error">Skill not found.</FormMessage>;
  const [skill, categories] = await Promise.all([
    adminGet<{ data: CatalogueSkill }>(`/admin/skills/${id}`),
    adminGet<{ data: CatalogueCategory[] }>("/admin/skill-categories"),
  ]);
  if (skill.status === "forbidden" || categories.status === "forbidden") return <AccessDenied what="the skills catalogue" />;

  return (
    <>
      <WorkspaceHeading title={skill.status === "ok" ? skill.data.data.name : "Skill"} intro="Changes apply to the catalogue only. People keep the entries they already have." />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        <CatalogueNav current="/app/admin/skills" />
        {skill.status !== "ok" || categories.status !== "ok" ? (
          <FormMessage tone="error">This skill could not be loaded.</FormMessage>
        ) : (
          <SkillEditor skill={skill.data.data} categories={categories.data.data} />
        )}
      </div>
    </>
  );
}
