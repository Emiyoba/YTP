"use client";

import Link from "next/link";
import { useState, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button, buttonVariants } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import { goTo } from "@/lib/navigation";
import { accessNotice, ENROL_NOTE, enrolPath, learningViewHref, type Enrolment, type EnrolmentSummary } from "@/lib/enrolments";

const link = "inline-flex min-h-11 items-center text-primary underline underline-offset-2";

/**
 * "Taking this course" on a course page (M8.6 A1, A2, A7). Signed out: sign in or register. Signed in: one tap to
 * enrol after the note about what the provider sees; once enrolled, Continue opens the next item.
 */
export function EnrolPanel({
  slug,
  access,
  where,
  enrolment,
}: {
  slug: string;
  access: "open" | "invitation" | "cohort";
  /** Which page it sits on: the public catalogue (signed out or in) or the signed-in Learning Centre. */
  where: "public-signed-out" | "public-signed-in" | "app";
  enrolment: EnrolmentSummary | null;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const here = `/app/learning/${slug}`;

  async function enrol() {
    setBusy(true);
    setError(null);
    try {
      const next = (await api.post<{ data: Enrolment }>(enrolPath(slug))).data;
      // A full load: the learning view may still be cached from before the learner left (A8).
      goTo(learningViewHref(next.id, next.continue_item_id));
    } catch (e) {
      setError(describeError(e));
      setBusy(false);
    }
  }

  let body: ReactNode;
  // M8.9 (S3): a cohort-only course is joined through an organisation's cohort; someone already in it carries on.
  if (access !== "open" && !(where === "app" && enrolment)) {
    body = (
      <p className="text-sm">
        {access === "cohort"
          ? "This course takes learners only through an organisation's cohort. If an organisation invites you, the invitation appears in My learning. Courses are free."
          : "This course takes learners by invitation from its provider. Courses are free."}
      </p>
    );
  } else if (where === "public-signed-out") {
    body = (
      <>
        <p className="text-sm">Courses are free. Sign in to enrol.</p>
        <p className="flex flex-wrap gap-x-4 text-sm">
          <Link href={`/login?next=${encodeURIComponent(here)}`} className={link}>
            Sign in to enrol
          </Link>
          <Link href="/register" className={link}>
            Create a free account
          </Link>
        </p>
      </>
    );
  } else if (where === "public-signed-in") {
    body = (
      <p className="text-sm">
        <Link href={here} className={link}>
          Open this course in your Learning Centre
        </Link>
      </p>
    );
  } else if (enrolment) {
    const notice = accessNotice(enrolment);
    body = (
      <>
        <p className="text-sm">
          {enrolment.status === "completed" ? "You completed this course." : `You are taking this course: ${enrolment.progress.percent}% done.`}
        </p>
        {notice && <p className="text-sm text-muted-foreground">{notice}</p>}
        <Link href={learningViewHref(enrolment.id, enrolment.status === "active" ? enrolment.continue_item_id : null)} className={buttonVariants({ className: "min-h-11" })}>
          {enrolment.status === "completed" ? "Open the course" : "Continue"}
        </Link>
      </>
    );
  } else {
    body = (
      <>
        <p className="text-sm">{ENROL_NOTE}</p>
        <Button type="button" className="min-h-11" onClick={enrol} disabled={busy}>
          {busy ? "Enrolling…" : "Enrol for free"}
        </Button>
      </>
    );
  }

  return (
    <section aria-labelledby="take-heading" className="space-y-3 rounded-xl border bg-secondary/40 p-4 sm:p-6">
      <h2 id="take-heading" className="font-semibold">
        Taking this course
      </h2>
      {body}
      {error && <FormMessage tone="error">{error}</FormMessage>}
    </section>
  );
}
