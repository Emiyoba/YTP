import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ReviewWorkspace } from "@/components/learning/review-workspace";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_REVIEWS, type ReviewDetail } from "@/lib/courses";

export const metadata: Metadata = { title: "Course review" };

type Props = PageProps<"/app/admin/learning/reviews/[versionId]">;

/** One course version under review (M8.4 §4.4). */
export default function CourseReviewPage({ params }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/reviews">
        {(user) => (hasPermission(user, "learning.review") ? <Review params={params} /> : <AccessDenied what="course reviews" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Review({ params }: Pick<Props, "params">) {
  const { versionId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(versionId)) notFound();
  const result = await adminGet<{ data: ReviewDetail }>(`${API_REVIEWS}/${versionId}`);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="course reviews" />;
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The course could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const d = result.data.data;
  return (
    <>
      <WorkspaceHeading
        title={d.version.title}
        intro={
          <Link href="/app/admin/learning/reviews" className="text-primary underline underline-offset-2">
            Back to the queue
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <ReviewWorkspace initial={d} />
      </div>
    </>
  );
}
