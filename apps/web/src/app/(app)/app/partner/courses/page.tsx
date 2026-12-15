import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { CourseListServer } from "@/components/learning/course-pages";

export const metadata: Metadata = { title: "Courses" };

/** A trainer's courses (M8.3 §4.4). */
export default function PartnerCoursesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="partner" path="/app/partner/courses">
        {() => <CourseListServer organisationId={null} base="/app/partner/courses" backHref="/app/partner" backLabel="Back to the overview" />}
      </WorkspaceGate>
    </Suspense>
  );
}
