import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { CourseEditorServer } from "@/components/learning/course-pages";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Course" };

/** A trainer's course editor (M8.3 §4.4). */
export default function PartnerCoursePage({ params, searchParams }: PageProps<"/app/partner/courses/[courseId]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="partner" path="/app/partner/courses">
        {() => <Editor params={params} searchParams={searchParams} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Editor({ params, searchParams }: Pick<PageProps<"/app/partner/courses/[courseId]">, "params" | "searchParams">) {
  const [{ courseId }, query] = await Promise.all([params, searchParams]);
  return <CourseEditorServer courseId={courseId} tabParam={first(query.tab)} base="/app/partner/courses" expectOrganisation={null} />;
}
