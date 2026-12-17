"use client";

import { useState } from "react";

import { ENROLMENT_STATUS_LABEL, type CourseLearner, type LearnerQuizResult } from "@/lib/enrolments";

function shortDate(iso: string | null): string {
  return iso ? new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" }) : "—";
}

/** M8.7 (K13): a quiz result in words; never the answers. */
export function quizResult(r: LearnerQuizResult): string {
  const tries = r.attempts_used === 1 ? "1 attempt" : `${r.attempts_used} attempts`;
  if (r.passed) return `Passed, ${r.best_score}% (${tries})`;
  if (r.attempts_used === 0) return "Not taken";
  return `Not passed, best ${r.best_score ?? 0}% (${tries})`;
}

/**
 * M8.6 (A11): who is taking the course. First names and progress only: never surnames, contact details or profiles.
 */
export function CourseLearners({ learners: all }: { learners: CourseLearner[] }) {
  // M8.9 (S13): the cohort each learner came through, and a filter by cohort.
  const cohorts = Array.from(new Set(all.map((l) => l.cohort).filter((c): c is string => !!c))).sort();
  const [cohort, setCohort] = useState("");
  const learners = cohort === "" ? all : all.filter((l) => (cohort === "-" ? !l.cohort : l.cohort === cohort));
  const hasQuizzes = learners.some((l) => (l.quizzes ?? []).length > 0);
  // M8.8 (L13): the kind issued, never the reference or the printed name.
  const issued = learners.filter((l) => l.certificate).length;
  return (
    <section aria-labelledby="learners-heading" className="space-y-3">
      <h2 id="learners-heading" className="text-lg font-semibold text-brand-navy">
        Learners
      </h2>
      <p className="text-sm text-muted-foreground">Learners agreed to share their first name and their progress in this course. YTP shows nothing else about them: for quizzes, only results, never answers.</p>
      {issued > 0 && <p className="text-sm">{issued === 1 ? "1 learner has received a certificate or record." : `${issued} learners have received a certificate or record.`}</p>}
      {cohorts.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <label htmlFor="learners-cohort" className="font-medium">
            Show
          </label>
          <select id="learners-cohort" value={cohort} onChange={(e) => setCohort(e.target.value)} className="min-h-11 rounded-md border border-input bg-background px-3">
            <option value="">All learners</option>
            {cohorts.map((c) => (
              <option key={c} value={c}>
                Cohort: {c}
              </option>
            ))}
            <option value="-">Not in a cohort</option>
          </select>
        </div>
      )}
      {learners.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm">{all.length === 0 ? "No one has enrolled yet." : "No learners match."}</p>
      ) : (
        // Focusable so keyboard users can scroll it on a phone.
        <div role="region" aria-label="Learners table" tabIndex={0} className="overflow-x-auto rounded-xl border focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none">
          <table className="w-full text-sm">
            <caption className="sr-only">Learners of this course</caption>
            <thead className="bg-muted/50 text-left">
              <tr>
                <th scope="col" className="px-3 py-2 font-medium">First name</th>
                {cohorts.length > 0 && (
                  <th scope="col" className="px-3 py-2 font-medium">
                    Cohort
                  </th>
                )}
                <th scope="col" className="px-3 py-2 font-medium">Status</th>
                <th scope="col" className="px-3 py-2 font-medium">Progress</th>
                {hasQuizzes && (
                  <th scope="col" className="px-3 py-2 font-medium">
                    Quizzes
                  </th>
                )}
                <th scope="col" className="px-3 py-2 font-medium">Certificate</th>
                <th scope="col" className="px-3 py-2 font-medium">Version</th>
                <th scope="col" className="px-3 py-2 font-medium">Last active</th>
              </tr>
            </thead>
            <tbody>
              {learners.map((l) => (
                <tr key={l.id} className="border-t">
                  <td className="px-3 py-2">{l.first_name ?? "Learner"}</td>
                  {cohorts.length > 0 && <td className="px-3 py-2">{l.cohort ?? "—"}</td>}
                  <td className="px-3 py-2">{ENROLMENT_STATUS_LABEL[l.status]}</td>
                  <td className="px-3 py-2">{l.percent}%</td>
                  {hasQuizzes && (
                    <td className="px-3 py-2">
                      {(l.quizzes ?? []).length === 0 ? (
                        "—"
                      ) : (
                        <ul className="space-y-1">
                          {(l.quizzes ?? []).map((r) => (
                            <li key={r.item_id}>
                              {r.title}: {quizResult(r)}
                            </li>
                          ))}
                        </ul>
                      )}
                    </td>
                  )}
                  <td className="px-3 py-2">{l.certificate === "certificate" ? "Certificate issued" : l.certificate === "record" ? "Record issued" : "None"}</td>
                  <td className="px-3 py-2">{l.version_no}</td>
                  <td className="px-3 py-2">{shortDate(l.last_activity_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
