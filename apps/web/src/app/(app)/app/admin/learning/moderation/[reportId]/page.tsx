import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningReportView } from "@/components/learning/learning-safety";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_LEARNING_MODERATION, type LearningReportDetail } from "@/lib/learning-safety";

export const metadata: Metadata = { title: "Learning report" };

type Props = PageProps<"/app/admin/learning/moderation/[reportId]">;

/** M8.10 (N8 to N12): one report, what it concerns, and the actions that fit. */
export default function LearningReportPage({ params }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/moderation">
        {(user) => (hasPermission(user, "learning.moderate") ? <Report params={params} /> : <AccessDenied what="learning moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Report({ params }: Pick<Props, "params">) {
  const { reportId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(reportId)) notFound();
  const result = await adminGet<{ data: LearningReportDetail }>(`${API_LEARNING_MODERATION}/reports/${reportId}`);
  if (result.status === "not_found") notFound();
  return (
    <>
      <WorkspaceHeading
        title="Learning report"
        intro={
          <Link href="/app/admin/learning/moderation" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            Back to learning moderation
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <LearningReportView initial={result.data.data} /> : <FormMessage tone="error">The report could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
