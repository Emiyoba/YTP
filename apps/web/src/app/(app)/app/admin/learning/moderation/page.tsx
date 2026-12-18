import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningAppeals } from "@/components/learning/learning-safety";
import { Badge } from "@/components/ui/badge";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_LEARNING_MODERATION, type LearningReportRow, type LearningStaffLists } from "@/lib/learning-safety";
import { shortDateTime } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Learning moderation" };

const TARGET: Record<LearningReportRow["target_type"], string> = { course: "Course", item: "Item", provider: "Provider" };

/** M8.10 (N8 to N12, N16): open reports, oldest first; requests for review; recent actions. */
export default function LearningModerationPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/moderation">
        {(user) => (hasPermission(user, "learning.moderate") ? <Moderation /> : <AccessDenied what="learning moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Moderation() {
  const [queue, lists] = await Promise.all([
    adminGet<{ data: LearningReportRow[] }>(`${API_LEARNING_MODERATION}/reports`),
    adminGet<{ data: LearningStaffLists }>(`${API_LEARNING_MODERATION}/lists`),
  ]);
  if (queue.status === "forbidden") return <AccessDenied what="learning moderation" />;
  return (
    <>
      <WorkspaceHeading
        title="Learning moderation"
        intro="Reports about courses, items and providers. Every action needs a reason the provider sees; the provider can ask once for a different moderator to review it. Reporters are never named to providers."
      />
      <div className="mx-auto w-full max-w-4xl space-y-8 px-4 py-8 sm:px-6">
        <section aria-labelledby="queue-heading" className="space-y-3">
          <h2 id="queue-heading" className="text-lg font-semibold text-brand-navy">
            Open reports
          </h2>
          {queue.status !== "ok" ? (
            <FormMessage tone="error">The reports could not be loaded. Try again shortly.</FormMessage>
          ) : queue.data.data.length === 0 ? (
            <p className="text-sm">No reports are open.</p>
          ) : (
            <ul className="space-y-2">
              {queue.data.data.map((r) => (
                <li key={r.id} className="rounded-lg border p-3 text-sm">
                  <Link href={`/app/admin/learning/moderation/${r.id}`} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
                    {TARGET[r.target_type]}: {r.course?.title ?? r.provider_name ?? "Removed"}
                    <span className="sr-only">, {r.reason_label}</span>
                  </Link>
                  <p>
                    {r.reason_label} · {r.provider_name ?? "Removed provider"} · {shortDateTime(r.created_at)}
                    {r.own && (
                      <>
                        {" "}
                        <Badge>Your own organisation</Badge>
                      </>
                    )}
                  </p>
                </li>
              ))}
            </ul>
          )}
        </section>
        {lists.status === "ok" ? <LearningAppeals initial={lists.data.data} /> : <FormMessage tone="error">The appeals could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
