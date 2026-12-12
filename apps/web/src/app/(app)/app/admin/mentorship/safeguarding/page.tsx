import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { adminGet, first } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { REPORT_TARGET_LABEL, STAFF_REASON_LABEL, shortDateTime, type StaffReportRow } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship safeguarding" };

const tabs = [
  { key: "open", label: "Open reports" },
  { key: "actioned", label: "Actioned" },
  { key: "dismissed", label: "Closed without action" },
] as const;

/** The mentorship safeguarding queue (M7.9a, M7_9_PLAN T4 to T6, D-199): safeguarding officers and moderators. */
export default function SafeguardingQueuePage({ searchParams }: PageProps<"/app/admin/mentorship/safeguarding">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/safeguarding">
        {(user) =>
          hasPermission(user, "mentorship.safeguarding") || hasPermission(user, "mentorship.moderate") ? (
            <Queue searchParams={searchParams} />
          ) : (
            <AccessDenied what="mentorship safeguarding" />
          )
        }
      </WorkspaceGate>
    </Suspense>
  );
}

async function Queue({ searchParams }: { searchParams: PageProps<"/app/admin/mentorship/safeguarding">["searchParams"] }) {
  const requested = first((await searchParams).tab);
  const tab = tabs.some((t) => t.key === requested) ? requested! : "open";
  const result = await adminGet<{ data: StaffReportRow[] }>(`/admin/mentorship/safeguarding/reports?status=${tab}`);
  if (result.status === "forbidden") return <AccessDenied what="mentorship safeguarding" />;

  return (
    <>
      <WorkspaceHeading
        title="Mentorship safeguarding"
        intro="Reports about mentor profiles, mentorships, messages, materials, sessions and programmes. Reporters are never named to the people they report."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <nav aria-label="Report lists" className="flex flex-wrap gap-2 text-sm">
          {tabs.map((t) => (
            <Link
              key={t.key}
              href={`/app/admin/mentorship/safeguarding?tab=${t.key}`}
              aria-current={t.key === tab ? "page" : undefined}
              className="inline-flex min-h-11 items-center rounded-full border px-4 aria-[current=page]:border-primary aria-[current=page]:text-primary"
            >
              {t.label}
            </Link>
          ))}
        </nav>
        {result.status !== "ok" ? (
          <FormMessage tone="error">The reports could not be loaded. Try again shortly.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-sm">No reports here.</p>
        ) : (
          <ul className="space-y-3">
            {result.data.data.map((r) => (
              <li key={r.id}>
                <article aria-label={`${REPORT_TARGET_LABEL[r.target_type]} report, ${shortDateTime(r.created_at)}`} className="space-y-1 rounded-lg border p-4 text-sm">
                  <p className="font-medium">
                    {REPORT_TARGET_LABEL[r.target_type]} · {STAFF_REASON_LABEL[r.reason]} {r.automatic && <Badge>Automatic</Badge>}
                  </p>
                  <p className="text-muted-foreground">
                    {r.subject ? `About ${r.subject} · ` : ""}from {r.reporter} · {shortDateTime(r.created_at)}
                  </p>
                  <Link href={`/app/admin/mentorship/safeguarding/${r.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    Open the {REPORT_TARGET_LABEL[r.target_type].toLowerCase()} report of {shortDateTime(r.created_at)}
                  </Link>
                </article>
              </li>
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
