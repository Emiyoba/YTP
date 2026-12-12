import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { SafeguardingReport } from "@/components/mentorship/mentorship-safety";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { StaffReportDetail } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship report" };

/** One mentorship report (M7.9a, T4, T6, T7). Opening it is audited by the API; each section opened is recorded. */
export default function SafeguardingReportPage({ params }: PageProps<"/app/admin/mentorship/safeguarding/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/safeguarding">
        {(user) =>
          hasPermission(user, "mentorship.safeguarding") || hasPermission(user, "mentorship.moderate") ? (
            <Report params={params} canModerate={hasPermission(user, "mentorship.moderate")} />
          ) : (
            <AccessDenied what="mentorship safeguarding" />
          )
        }
      </WorkspaceGate>
    </Suspense>
  );
}

async function Report({ params, canModerate }: { params: PageProps<"/app/admin/mentorship/safeguarding/[id]">["params"]; canModerate: boolean }) {
  const { id } = await params;
  const result = /^[0-9a-f-]{36}$/i.test(id) ? await adminGet<{ data: StaffReportDetail }>(`/admin/mentorship/safeguarding/reports/${id}`) : null;
  if (result?.status === "forbidden") return <AccessDenied what="mentorship safeguarding" />;

  return (
    <>
      <WorkspaceHeading title="Mentorship report" intro="Judge what was reported; open the reported mentorship only as far as you need to." />
      <div className="mx-auto w-full max-w-4xl space-y-4 px-4 py-8 sm:px-6">
        {result?.status === "ok" ? (
          <SafeguardingReport initial={result.data.data} canModerate={canModerate} />
        ) : (
          <FormMessage tone="error">This report could not be found.</FormMessage>
        )}
        <Link href="/app/admin/mentorship/safeguarding" className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
          Back to the safeguarding queue
        </Link>
      </div>
    </>
  );
}
