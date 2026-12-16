import Link from "next/link";
import { notFound } from "next/navigation";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CourseEditor, type EditorTab } from "@/components/learning/course-editor";
import { CourseList } from "@/components/learning/course-list";
import { adminGet } from "@/lib/auth/admin-data";
import type { CourseLearner } from "@/lib/enrolments";
import { API_COURSES, type AuthoringOptions, type AuthoringProvider, type Course, type CourseSummary, type HistoryEntry } from "@/lib/courses";

const TABS: EditorTab[] = ["page", "structure", "instructors", "rights", "preview", "review", "learners"];

function LoadError({ what }: { what: string }) {
  return (
    <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
      <FormMessage tone="error">{what} could not be loaded. Try again shortly.</FormMessage>
    </div>
  );
}

/**
 * The course list of one provider side (M8.3 §4.4): the trainer's own (`organisationId` null) or one
 * organisation's. Server part: the first data comes from here (D-166).
 */
export async function CourseListServer({ organisationId, base, backHref, backLabel }: { organisationId: string | null; base: string; backHref: string; backLabel: string }) {
  const result = await adminGet<{ data: CourseSummary[]; providers: AuthoringProvider[] }>(API_COURSES);
  if (result.status !== "ok") return <LoadError what="The courses" />;
  const provider = result.data.providers.find((p) => (organisationId ? p.organisation_id === organisationId : p.kind === "trainer")) ?? null;
  const courses = result.data.data.filter((c) => (organisationId ? c.provider.organisation_id === organisationId : c.provider.kind === "trainer"));
  const reason =
    provider === null
      ? organisationId
        ? "This organisation isn't a learning provider yet, or you don't hold the Learning manager permission. See the organisation's Learning section."
        : "Create your provider record on the Overview page first."
      : provider.can_create
        ? null
        : provider.status === "approved"
          ? "You can read these courses. Writing them needs the Learning manager permission."
          : "The provider isn't approved at the moment, so courses can't be created or changed.";

  return (
    <>
      <WorkspaceHeading
        title="Courses"
        intro={
          <>
            Write courses for the YTP Learning Centre. YTP reviews each course before it is published; learners find published courses when the Learning Centre opens.{" "}
            <Link href={backHref} className="text-primary underline underline-offset-2">
              {backLabel}
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <CourseList courses={courses} provider={provider} base={base} readOnlyReason={reason} />
      </div>
    </>
  );
}

/** One course's editor; `tab` comes from `?tab=`. */
export async function CourseEditorServer({ courseId, tabParam, base, expectOrganisation }: { courseId: string; tabParam: string | undefined; base: string; expectOrganisation: string | null }) {
  if (!/^[0-9a-f-]{36}$/i.test(courseId)) notFound();
  const [course, options] = await Promise.all([adminGet<{ data: Course }>(`${API_COURSES}/${courseId}`), adminGet<{ data: AuthoringOptions }>("/learning/authoring/options")]);
  if (course.status === "not_found" || course.status === "forbidden") notFound();
  if (course.status !== "ok" || options.status !== "ok") return <LoadError what="The course" />;
  const data = course.data.data;
  // Each course opens under its own provider's address only.
  if ((data.provider.organisation_id ?? null) !== expectOrganisation) notFound();
  const tab = TABS.includes(tabParam as EditorTab) && (tabParam !== "instructors" || data.is_organisation) ? (tabParam as EditorTab) : "page";
  const history = tab === "review" ? await adminGet<{ data: HistoryEntry[] }>(`${API_COURSES}/${courseId}/history`) : null;
  const learners = tab === "learners" ? await adminGet<{ data: CourseLearner[] }>(`${API_COURSES}/${courseId}/learners`) : null;

  return (
    <>
      <WorkspaceHeading
        title={data.version.title}
        intro={
          <Link href={base} className="text-primary underline underline-offset-2">
            Back to the courses
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <CourseEditor key={tab} initial={data} options={options.data.data} tab={tab} base={base} history={history?.status === "ok" ? history.data.data : []} learners={learners?.status === "ok" ? learners.data.data : []} />
      </div>
    </>
  );
}
