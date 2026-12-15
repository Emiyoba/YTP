import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { AdminProviders } from "@/components/learning/admin-providers";
import { adminGet, first } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { PROVIDER_STATUS_LABEL, type ProviderStatus, type StaffProvider } from "@/lib/learning";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Learning providers" };

type SearchParams = Promise<Record<string, string | string[] | undefined>>;
const FILTERS: (ProviderStatus | "")[] = ["requested", "approved", "suspended", "refused", "withdrawn", ""];

/** Learning providers (M8.2 §11.2): staff holding `learning.providers.manage` approve, refuse, suspend and reinstate. */
export default function LearningProvidersPage({ searchParams }: { searchParams: SearchParams }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/providers">
        {(user) => (hasPermission(user, "learning.providers.manage") ? <Providers searchParams={searchParams} /> : <AccessDenied what="learning providers" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Providers({ searchParams }: { searchParams: SearchParams }) {
  const raw = first((await searchParams).status);
  const status = FILTERS.includes(raw as ProviderStatus) ? (raw as ProviderStatus) : raw === "all" ? "" : "requested";
  const result = await adminGet<{ data: StaffProvider[]; counts: Partial<Record<ProviderStatus, number>> }>(`/admin/learning/providers${status ? `?status=${status}` : ""}`);
  if (result.status === "forbidden") return <AccessDenied what="learning providers" />;
  const counts = result.status === "ok" ? result.data.counts : {};

  return (
    <>
      <WorkspaceHeading
        title="Learning providers"
        intro="Organisations ask to offer courses in the Learning Centre; approve only verified organisations you are satisfied with. Trainers holding the Training Partner role are approved at once. Refusing and suspending need a reason, which the provider sees."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <nav aria-label="Filter by status" className="flex flex-wrap gap-2">
          {FILTERS.map((f) => {
            const current = f === status;
            const label = f === "" ? "All" : `${PROVIDER_STATUS_LABEL[f]} (${counts[f] ?? 0})`;
            return (
              <Link
                key={f || "all"}
                href={`/app/admin/learning/providers?status=${f || "all"}`}
                aria-current={current ? "page" : undefined}
                className={cn("inline-flex min-h-11 items-center rounded-full border px-4 text-sm", current ? "border-primary bg-primary text-primary-foreground" : "hover:bg-secondary")}
              >
                {label}
              </Link>
            );
          })}
        </nav>
        {result.status === "ok" ? (
          <AdminProviders key={status} initial={result.data.data} />
        ) : (
          <FormMessage tone="error">The list could not be loaded. Try again shortly.</FormMessage>
        )}
      </div>
    </>
  );
}
