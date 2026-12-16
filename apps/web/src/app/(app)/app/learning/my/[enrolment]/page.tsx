import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningView } from "@/components/learning/learning-view";
import { adminGet } from "@/lib/auth/admin-data";
import { API_ENROLMENTS, type Enrolment } from "@/lib/enrolments";

export const metadata: Metadata = { title: "Course", robots: { index: false } };

type Params = Promise<{ enrolment: string }>;

/** M8.6 (A4 to A7): one course being taken. Someone else's enrolment is a 404. */
async function View({ params }: { params: Params }) {
  const { enrolment } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(enrolment)) notFound();
  const result = await adminGet<{ data: Enrolment }>(`${API_ENROLMENTS}/${enrolment}`);
  if (result.status === "not_found" || result.status === "forbidden") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This course could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const data = result.data.data;
  return (
    <>
      <WorkspaceHeading
        title={data.version.title}
        intro={
          <Link href="/app/learning/my" className="text-primary underline underline-offset-2">
            Back to My learning
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <LearningView initial={data} />
      </div>
    </>
  );
}

export default function LearningViewPage(props: { params: Params }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <View {...props} />
    </Suspense>
  );
}
