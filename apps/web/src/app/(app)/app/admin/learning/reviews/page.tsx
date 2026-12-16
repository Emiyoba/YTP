import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ReviewQueue } from "@/components/learning/review-queue";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_REVIEWS, type ReviewQueueRow } from "@/lib/courses";

export const metadata: Metadata = { title: "Course reviews" };

/** The course review queue (M8.4, V7): Learning Reviewers only (Z2). */
export default function CourseReviewsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/reviews">
        {(user) => (hasPermission(user, "learning.review") ? <Queue /> : <AccessDenied what="course reviews" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Queue() {
  const result = await adminGet<{ data: ReviewQueueRow[] }>(API_REVIEWS);
  if (result.status === "forbidden") return <AccessDenied what="course reviews" />;
  return (
    <>
      <WorkspaceHeading
        title="Course reviews"
        intro="Courses providers have sent to YTP. Take one to review it; nobody reviews their own organisation's course or a course they helped write."
      />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <ReviewQueue rows={result.data.data} /> : <FormMessage tone="error">The queue could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
