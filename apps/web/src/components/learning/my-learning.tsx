import Link from "next/link";

import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { MyCertificates } from "@/components/learning/certificate-panel";
import { KIND_SHORT, type Certificate } from "@/lib/certificates";
import { accessNotice, ENROLMENT_STATUS_LABEL, learningViewHref, type EnrolmentSummary } from "@/lib/enrolments";

/** A progress bar with its words; the words carry the meaning, the bar only shows it. */
export function ProgressBar({ percent, label }: { percent: number; label: string }) {
  return (
    <div className="space-y-1">
      <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent} className="h-2 w-full overflow-hidden rounded-full bg-muted">
        <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
      </div>
    </div>
  );
}

function progressText(e: EnrolmentSummary): string {
  if (e.progress.required === 0) return "No required items";
  return `${e.progress.done} of ${e.progress.required} required items done (${e.progress.percent}%)`;
}

/** One course in My learning or on the Talent overview (A7, A13). */
export function EnrolmentCard({ enrolment: e }: { enrolment: EnrolmentSummary }) {
  const notice = accessNotice(e);
  const action = e.access === "left" ? null : e.status === "active" && e.access === "full" ? "Continue" : "Open";
  return (
    <li className="space-y-3 rounded-xl border bg-card p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <h3 className="font-medium break-words">{e.course.title}</h3>
          <p className="text-sm text-muted-foreground">{e.course.provider}</p>
        </div>
        <Badge variant={e.status === "completed" ? "default" : "secondary"}>{ENROLMENT_STATUS_LABEL[e.status]}</Badge>
      </div>
      <ProgressBar percent={e.progress.percent} label={`Progress in ${e.course.title}`} />
      <p className="text-sm">{progressText(e)}</p>
      {notice && <p className="text-sm text-muted-foreground">{notice}</p>}
      {/* M8.8 (L1, L14): a completed course that offers a certificate or record not yet asked for. */}
      {e.can_get && <p className="text-sm font-medium">You can get your {KIND_SHORT[e.can_get]}: open the course to confirm the name to print.</p>}
      <p className="flex flex-wrap gap-3">
        {action && (
          <Link
            href={learningViewHref(e.id, action === "Continue" ? e.continue_item_id : null)}
            aria-label={`${action}: ${e.course.title}`}
            className={buttonVariants({ variant: action === "Continue" ? "default" : "outline", className: "min-h-11" })}
          >
            {action}
          </Link>
        )}
        <Link
          href={`/app/learning/${e.course.slug}`}
          aria-label={`${e.access === "left" ? "Enrol again" : "Course page"}: ${e.course.title}`}
          className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2"
        >
          {e.access === "left" ? "Enrol again" : "Course page"}
        </Link>
      </p>
    </li>
  );
}

/** A13: the courses this person is taking, has finished or has left. */
export function MyLearning({ enrolments, certificates = [] }: { enrolments: EnrolmentSummary[]; certificates?: Certificate[] }) {
  if (enrolments.length === 0 && certificates.length === 0) {
    return (
      <div className="space-y-2 rounded-xl border border-dashed p-6 text-center">
        <p className="font-medium">You haven&apos;t started a course yet.</p>
        <p className="text-sm text-muted-foreground">Courses on YTP are free.</p>
        <Link href="/app/learning" className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
          Browse the Learning Centre
        </Link>
      </div>
    );
  }
  const groups: [string, EnrolmentSummary[]][] = [
    ["In progress", enrolments.filter((e) => e.status === "active")],
    ["Completed", enrolments.filter((e) => e.status === "completed")],
    ["Left or ended", enrolments.filter((e) => e.status === "withdrawn" || e.status === "expired")],
  ];
  return (
    <div className="space-y-8">
      {groups
        .filter(([, list]) => list.length > 0)
        .map(([title, list]) => (
          <section key={title} aria-label={title} className="space-y-3">
            <h2 className="text-lg font-semibold text-brand-navy">{title}</h2>
            <ul className="space-y-3">
              {list.map((e) => (
                <EnrolmentCard key={e.id} enrolment={e} />
              ))}
            </ul>
          </section>
        ))}
      <MyCertificates certificates={certificates} />
    </div>
  );
}
