import Link from "next/link";

import { CourseImage } from "@/components/learning/catalogue";
import { EnrolPanel } from "@/components/learning/enrol-panel";
import { hoursText, itemsText, languageText, type CataloguePage } from "@/lib/catalogue";
import { LEVEL_LABEL, longDate } from "@/lib/courses";
import type { EnrolmentSummary } from "@/lib/enrolments";

/**
 * A course page (M8.5 B6, B8): what the course teaches and an outline, never its content. M8.6: the "Taking this
 * course" panel enrols or continues. `base` is the catalogue it belongs to; `where` decides the panel's invitation.
 */
export function CatalogueCoursePage({
  course,
  base,
  where,
  enrolment = null,
}: {
  course: CataloguePage;
  base: string;
  where: "public-signed-out" | "public-signed-in" | "app";
  enrolment?: EnrolmentSummary | null;
}) {
  const facts: [string, string | null][] = [
    ["Category", course.category?.name ?? null],
    ["Level", course.level ? (LEVEL_LABEL[course.level] ?? course.level) : null],
    ["Language", languageText(course)],
    ["Time", hoursText(course.estimated_hours)],
    ["At the end", course.awards === "certificate" ? "A certificate of completion" : course.awards === "record" ? "A record of completion" : null],
    ["Updated", course.published_at ? longDate(course.published_at) : null],
  ];
  const lessons = course.outline.reduce((n, m) => n + m.lessons.length, 0);

  return (
    <div className="mx-auto w-full max-w-5xl space-y-8 px-4 py-8 sm:px-6">
      <p className="text-sm">
        <Link href={base} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          All courses
        </Link>
      </p>
      <div className="grid gap-6 md:grid-cols-[1fr_20rem] md:items-start">
        <div className="min-w-0 space-y-4">
          <h1 className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">{course.title}</h1>
          <p className="text-muted-foreground">
            Offered by{" "}
            {course.provider.organisation_id ? (
              <Link href={`/organisations/${course.provider.organisation_id}`} className="text-primary underline underline-offset-2">
                {course.provider.name}
              </Link>
            ) : (
              <span className="font-medium text-foreground">{course.provider.name}</span>
            )}{" "}
            ({course.provider.kind === "organisation" ? "organisation" : "individual trainer"})
          </p>
          {course.summary && <p className="whitespace-pre-line">{course.summary}</p>}
        </div>
        <CourseImage course={course} />
      </div>

      <EnrolPanel slug={course.slug} access={course.access} where={where} enrolment={enrolment} />

      <dl className="grid grid-cols-2 gap-4 rounded-xl border bg-card p-4 text-sm sm:grid-cols-3 sm:p-6 lg:grid-cols-5">
        {facts
          .filter((f): f is [string, string] => f[1] !== null)
          .map(([term, value]) => (
            <div key={term}>
              <dt className="text-muted-foreground">{term}</dt>
              <dd className="font-medium">{value}</dd>
            </div>
          ))}
      </dl>

      {course.objectives.length > 0 && (
        <section aria-labelledby="objectives-heading" className="space-y-2">
          <h2 id="objectives-heading" className="text-lg font-semibold text-brand-navy">
            What you will learn
          </h2>
          <ul className="list-disc space-y-1 pl-5">
            {course.objectives.map((o, i) => (
              <li key={i}>{o}</li>
            ))}
          </ul>
        </section>
      )}

      {course.prerequisites && (
        <section aria-labelledby="before-heading" className="space-y-2">
          <h2 id="before-heading" className="text-lg font-semibold text-brand-navy">
            Before you start
          </h2>
          <p className="whitespace-pre-line">{course.prerequisites}</p>
        </section>
      )}

      <section aria-labelledby="outline-heading" className="space-y-3">
        <h2 id="outline-heading" className="text-lg font-semibold text-brand-navy">
          Course outline
        </h2>
        <p className="text-sm text-muted-foreground">
          {course.outline.length} {course.outline.length === 1 ? "module" : "modules"}, {lessons} {lessons === 1 ? "lesson" : "lessons"}
        </p>
        <ol aria-label="Modules" className="space-y-3">
          {course.outline.map((m, i) => (
            <li key={i} className="rounded-xl border bg-card p-4">
              <h3 className="font-medium">
                Module {i + 1}: {m.title}
              </h3>
              {m.summary && <p className="mt-1 text-sm text-muted-foreground">{m.summary}</p>}
              <ol className="mt-2 space-y-1 text-sm">
                {m.lessons.map((l, j) => (
                  <li key={j}>
                    {l.title}
                    <span className="text-muted-foreground"> · {itemsText(l.items)}</span>
                  </li>
                ))}
              </ol>
            </li>
          ))}
        </ol>
      </section>

      {course.provider.about && (
        <section aria-labelledby="provider-heading" className="space-y-2">
          <h2 id="provider-heading" className="text-lg font-semibold text-brand-navy">
            About {course.provider.name}
          </h2>
          <p className="whitespace-pre-line">{course.provider.about}</p>
        </section>
      )}
    </div>
  );
}

/** B11: a course that is not (or no longer) in the catalogue. */
export function CourseUnavailable({ base }: { base: string }) {
  return (
    <div className="mx-auto w-full max-w-3xl space-y-3 px-4 py-12 text-center sm:px-6">
      <h1 className="text-2xl font-bold text-brand-navy">This course isn&apos;t available on YTP at the moment.</h1>
      <p className="text-muted-foreground">It may have been taken down by its provider. Other courses are in the Learning Centre.</p>
      <p>
        <Link href={base} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Browse the Learning Centre
        </Link>
      </p>
    </div>
  );
}
