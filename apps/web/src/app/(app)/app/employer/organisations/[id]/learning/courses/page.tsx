import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { CourseListServer } from "@/components/learning/course-pages";

export const metadata: Metadata = { title: "Courses" };

/** An organisation's courses (M8.3 §4.4): Learning managers write; owners and assigned instructors read. */
export default function OrganisationCoursesPage({ params }: PageProps<"/app/employer/organisations/[id]/learning/courses">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <List params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function List({ params }: Pick<PageProps<"/app/employer/organisations/[id]/learning/courses">, "params">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const learning = `/app/employer/organisations/${id}/learning`;
  return <CourseListServer organisationId={id} base={`${learning}/courses`} backHref={learning} backLabel="Back to the organisation's Learning section" />;
}
