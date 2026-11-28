import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { TermReview } from "@/components/app/catalogue-admin";
import { CatalogueNav } from "@/components/app/catalogue-nav";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { CatalogueCategory, CatalogueTermRow, ReferenceOption } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Custom terms" };

const kinds = [
  { value: "skill", label: "Skills" },
  { value: "language", label: "Languages" },
] as const;
const statuses = [
  { value: "open", label: "To review" },
  { value: "added", label: "Added" },
  { value: "aliased", label: "Linked" },
  { value: "dismissed", label: "Dismissed" },
] as const;

export default function CatalogueTermsPage({ searchParams }: PageProps<"/app/admin/catalogue-terms">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/catalogue-terms">
        {(user) => (hasPermission(user, "skills.catalogue.manage") ? <Terms searchParams={searchParams} /> : <AccessDenied what="the skills catalogue" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Terms({ searchParams }: { searchParams: PageProps<"/app/admin/catalogue-terms">["searchParams"] }) {
  const params = await searchParams;
  const kind = kinds.some((k) => k.value === first(params.kind)) ? (first(params.kind) as "skill" | "language") : "skill";
  const status = statuses.some((s) => s.value === first(params.status)) ? first(params.status)! : "open";
  const [terms, categories, languages] = await Promise.all([
    adminGet<{ data: CatalogueTermRow[]; threshold: number }>(`/admin/catalogue-terms${query({ kind, status })}`),
    adminGet<{ data: CatalogueCategory[] }>("/admin/skill-categories"),
    adminGet<{ data: ReferenceOption[] }>("/reference/languages"),
  ]);
  if (terms.status === "forbidden") return <AccessDenied what="the skills catalogue" />;

  return (
    <>
      <WorkspaceHeading
        title="Custom terms"
        intro="Anonymous summaries of wording people typed themselves. You see the wording and how many people use it, never who. Decisions improve the catalogue only: nobody's profile is changed."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <CatalogueNav current="/app/admin/catalogue-terms" />
        <nav aria-label="Term type" className="flex flex-wrap gap-2 text-sm">
          {kinds.map((k) => (
            <Link key={k.value} href={`/app/admin/catalogue-terms${query({ kind: k.value, status })}`} aria-current={k.value === kind ? "page" : undefined} className="rounded-full border px-3 py-1.5 aria-[current=page]:border-primary aria-[current=page]:text-primary">
              {k.label}
            </Link>
          ))}
        </nav>
        <nav aria-label="Review status" className="flex flex-wrap gap-2 text-sm">
          {statuses.map((s) => (
            <Link key={s.value} href={`/app/admin/catalogue-terms${query({ kind, status: s.value })}`} aria-current={s.value === status ? "page" : undefined} className="rounded-full border px-3 py-1.5 aria-[current=page]:border-primary aria-[current=page]:text-primary">
              {s.label}
            </Link>
          ))}
        </nav>
        {terms.status !== "ok" || categories.status !== "ok" || languages.status !== "ok" ? (
          <FormMessage tone="error">Custom terms could not be loaded.</FormMessage>
        ) : (
          <TermReview kind={kind} rows={terms.data.data} threshold={terms.data.threshold} categories={categories.data.data} languages={languages.data.data} />
        )}
      </div>
    </>
  );
}
