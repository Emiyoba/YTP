import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { QuizTaking } from "@/components/learning/quiz-taking";
import { adminGet } from "@/lib/auth/admin-data";
import { API_ENROLMENTS, learningViewHref, type QuizAttempt } from "@/lib/enrolments";

export const metadata: Metadata = { title: "Quiz", robots: { index: false } };

type Params = Promise<{ enrolment: string; attempt: string }>;

const UUID = /^[0-9a-f-]{36}$/i;

/** M8.7: one quiz attempt. Someone else's attempt is a 404. */
async function View({ params }: { params: Params }) {
  const { enrolment, attempt } = await params;
  if (!UUID.test(enrolment) || !UUID.test(attempt)) notFound();
  const result = await adminGet<{ data: QuizAttempt }>(`${API_ENROLMENTS}/${enrolment}/attempts/${attempt}`);
  if (result.status === "not_found" || result.status === "forbidden") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This quiz could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const data = result.data.data;
  return (
    <>
      <WorkspaceHeading
        title={data.quiz.title}
        intro={
          // A plain link (full load), so the learning view shows the quiz's latest state.
          <a href={learningViewHref(enrolment, data.quiz.item_id)} className="text-primary underline underline-offset-2">
            Back to the course
          </a>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <QuizTaking enrolment={enrolment} initial={data} />
      </div>
    </>
  );
}

export default function QuizPage(props: { params: Params }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <View {...props} />
    </Suspense>
  );
}
