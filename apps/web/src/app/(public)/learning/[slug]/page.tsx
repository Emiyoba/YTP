import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { CatalogueCoursePage } from "@/components/learning/catalogue-course";
import { getSession } from "@/lib/auth/session";
import { getCatalogueCourse } from "@/lib/catalogue";

type Params = Promise<{ slug: string }>;

/** B13: each course page has its own title and description. */
export async function generateMetadata({ params }: { params: Params }): Promise<Metadata> {
  const { slug } = await params;
  const result = /^[a-z0-9-]{1,140}$/.test(slug) ? await getCatalogueCourse(slug) : null;
  if (result?.status !== "ok") return { title: "Course", robots: { index: false } };
  return { title: result.data.data.title, description: result.data.data.summary ?? undefined };
}

/** A public course page (M8.5 B6, B11). */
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
  const session = await getSession();
  return <CatalogueCoursePage course={result.data.data} base="/learning" where={session.status === "authenticated" ? "public-signed-in" : "public-signed-out"} />;
}

export default function PublicCoursePage(props: { params: Params }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <CourseView {...props} />
    </Suspense>
  );
}
