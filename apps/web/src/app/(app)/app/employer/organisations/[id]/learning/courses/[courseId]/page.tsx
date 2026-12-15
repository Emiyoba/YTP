import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { CourseEditorServer } from "@/components/learning/course-pages";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Course" };

type Props = PageProps<"/app/employer/organisations/[id]/learning/courses/[courseId]">;

/** An organisation's course editor (M8.3 §4.4). */
export default function OrganisationCoursePage({ params, searchParams }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Editor params={params} searchParams={searchParams} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Editor({ params, searchParams }: Pick<Props, "params" | "searchParams">) {
  const [{ id, courseId }, query] = await Promise.all([params, searchParams]);
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  return <CourseEditorServer courseId={courseId} tabParam={first(query.tab)} base={`/app/employer/organisations/${id}/learning/courses`} expectOrganisation={id} />;
}
