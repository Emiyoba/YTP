import { ENROLMENT_STATUS_LABEL, type CourseLearner } from "@/lib/enrolments";

function shortDate(iso: string | null): string {
  return iso ? new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" }) : "—";
}

/**
 * M8.6 (A11): who is taking the course. First names and progress only: never surnames, contact details or profiles.
 */
export function CourseLearners({ learners }: { learners: CourseLearner[] }) {
  return (
    <section aria-labelledby="learners-heading" className="space-y-3">
      <h2 id="learners-heading" className="text-lg font-semibold text-brand-navy">
        Learners
      </h2>
      <p className="text-sm text-muted-foreground">Learners agreed to share their first name and their progress in this course. YTP shows nothing else about them.</p>
      {learners.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm">No one has enrolled yet.</p>
      ) : (
        // Focusable so keyboard users can scroll it on a phone.
        <div role="region" aria-label="Learners table" tabIndex={0} className="overflow-x-auto rounded-xl border focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none">
          <table className="w-full text-sm">
            <caption className="sr-only">Learners of this course</caption>
            <thead className="bg-muted/50 text-left">
              <tr>
                <th scope="col" className="px-3 py-2 font-medium">First name</th>
                <th scope="col" className="px-3 py-2 font-medium">Status</th>
                <th scope="col" className="px-3 py-2 font-medium">Progress</th>
                <th scope="col" className="px-3 py-2 font-medium">Version</th>
                <th scope="col" className="px-3 py-2 font-medium">Last active</th>
              </tr>
            </thead>
            <tbody>
              {learners.map((l) => (
                <tr key={l.id} className="border-t">
                  <td className="px-3 py-2">{l.first_name ?? "Learner"}</td>
                  <td className="px-3 py-2">{ENROLMENT_STATUS_LABEL[l.status]}</td>
                  <td className="px-3 py-2">{l.percent}%</td>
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
