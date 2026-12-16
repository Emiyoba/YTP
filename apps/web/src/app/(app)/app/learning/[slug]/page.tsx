import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { CatalogueCoursePage } from "@/components/learning/catalogue-course";
import { adminGet } from "@/lib/auth/admin-data";
import { getCatalogueCourse } from "@/lib/catalogue";
import { courseEnrolmentPath, type EnrolmentSummary } from "@/lib/enrolments";

type Params = Promise<{ slug: string }>;

/** B13: each course page has its own title and description. */
export async function generateMetadata({ params }: { params: Params }): Promise<Metadata> {
  const { slug } = await params;
  const result = /^[a-z0-9-]{1,140}$/.test(slug) ? await getCatalogueCourse(slug) : null;
  if (result?.status !== "ok") return { title: "Course", robots: { index: false } };
  return { title: result.data.data.title, description: result.data.data.summary ?? undefined };
}

/** A course page for signed-in people (M8.5 B1, B6, B11), with enrol or Continue (M8.6). */
async function CourseView({ params }: { params: Params }) {
  const { slug } = await params;
  if (!/^[a-z0-9-]{1,140}$/.test(slug)) notFound();
  const result = await getCatalogueCourse(slug);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This course could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  // M8.6: the learner's place on this course, if any (first data from the server, D-166).
  const mine = await adminGet<{ data: EnrolmentSummary | null }>(courseEnrolmentPath(slug));
  return <CatalogueCoursePage course={result.data.data} base="/app/learning" where="app" enrolment={mine.status === "ok" ? mine.data.data : null} />;
}

export default function AppCoursePage(props: { params: Params }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <CourseView {...props} />
    </Suspense>
  );
}
