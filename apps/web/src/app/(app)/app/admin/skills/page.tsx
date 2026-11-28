import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { NewSkillForm } from "@/components/app/catalogue-admin";
import { CatalogueNav } from "@/components/app/catalogue-nav";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { CatalogueCategory, CatalogueSkill, Paginated } from "@/lib/auth/types";
import { statusLabels } from "@/lib/talent-labels";

export const metadata: Metadata = { title: "Skills catalogue" };

export default function CatalogueSkillsPage({ searchParams }: PageProps<"/app/admin/skills">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/skills">
        {(user) => (hasPermission(user, "skills.catalogue.manage") ? <Catalogue searchParams={searchParams} /> : <AccessDenied what="the skills catalogue" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Catalogue({ searchParams }: { searchParams: PageProps<"/app/admin/skills">["searchParams"] }) {
  const params = await searchParams;
  const filters = { search: first(params.search), status: first(params.status), category: first(params.category), page: first(params.page) };
  const [skills, categories] = await Promise.all([
    adminGet<Paginated<CatalogueSkill>>(`/admin/skills${query(filters)}`),
    adminGet<{ data: CatalogueCategory[] }>("/admin/skill-categories"),
  ]);
  if (skills.status === "forbidden" || categories.status === "forbidden") return <AccessDenied what="the skills catalogue" />;

  return (
    <>
      <WorkspaceHeading
        title="Skills catalogue"
        intro="The standard list people can choose from. People can always add skills in their own words too; nothing here approves or changes anyone's profile."
      />
      <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <CatalogueNav current="/app/admin/skills" />
        {skills.status !== "ok" || categories.status !== "ok" ? (
          <FormMessage tone="error">The catalogue could not be loaded. Try again shortly.</FormMessage>
        ) : (
          <>
            <form method="get" aria-label="Filter skills" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
              <div className="space-y-1.5">
                <label htmlFor="search" className="text-sm font-medium">
                  Search names and aliases
                </label>
                <input id="search" name="search" defaultValue={filters.search ?? ""} maxLength={80} className="block h-11 w-full rounded-md border bg-background px-3 text-sm" />
              </div>
              <div className="space-y-1.5">
                <label htmlFor="status" className="text-sm font-medium">
                  Status
                </label>
                <select id="status" name="status" defaultValue={filters.status ?? ""} className="block h-11 rounded-md border bg-background px-3 text-sm">
                  <option value="">Any</option>
                  {Object.entries(statusLabels).map(([v, l]) => (
                    <option key={v} value={v}>
                      {l}
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <label htmlFor="category" className="text-sm font-medium">
                  Category
                </label>
                <select id="category" name="category" defaultValue={filters.category ?? ""} className="block h-11 max-w-56 rounded-md border bg-background px-3 text-sm">
                  <option value="">Any</option>
                  {categories.data.data.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
              <Button type="submit" variant="outline" className="h-11">
                Filter
              </Button>
            </form>

            <p className="text-sm text-muted-foreground">{skills.data.meta.total} skills</p>
            <ul className="divide-y rounded-xl border bg-card" aria-label="Catalogue skills">
              {skills.data.data.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 p-4">
                  <div>
                    <Link href={`/app/admin/skills/${s.id}`} className="font-medium text-primary underline underline-offset-2">
                      {s.name}
                    </Link>
                    <p className="text-sm text-muted-foreground">
                      {s.category?.name}
                      {s.aliases.length > 0 && ` · also: ${s.aliases.map((a) => a.alias).join(", ")}`}
                    </p>
                  </div>
                  <div className="flex gap-2">
                    {s.status !== "active" && <Badge variant="outline">{statusLabels[s.status]}</Badge>}
                    {s.replaced_by && <Badge variant="outline">Replaced by {s.replaced_by.name}</Badge>}
                  </div>
                </li>
              ))}
            </ul>
            {skills.data.meta.last_page > 1 && (
              <nav aria-label="Pages" className="flex items-center gap-3 text-sm">
                {skills.data.meta.current_page > 1 && (
                  <Link href={`/app/admin/skills${query({ ...filters, page: String(skills.data.meta.current_page - 1) })}`} className="text-primary underline underline-offset-2">
                    Previous
                  </Link>
                )}
                <span>
                  Page {skills.data.meta.current_page} of {skills.data.meta.last_page}
                </span>
                {skills.data.meta.current_page < skills.data.meta.last_page && (
                  <Link href={`/app/admin/skills${query({ ...filters, page: String(skills.data.meta.current_page + 1) })}`} className="text-primary underline underline-offset-2">
                    Next
                  </Link>
                )}
              </nav>
            )}
            <NewSkillForm categories={categories.data.data} />
          </>
        )}
      </div>
    </>
  );
}
