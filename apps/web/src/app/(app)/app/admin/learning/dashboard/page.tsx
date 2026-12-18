import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { countLabel, type LearningDashboardData, type SmallCount } from "@/lib/learning-safety";

export const metadata: Metadata = { title: "Learning dashboard" };

/** M8.10 (N13): the state of the Learning Centre in counts; learner counts below 5 are suppressed (Z3). */
export default function LearningDashboardPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/dashboard">
        {(user) => (hasPermission(user, "learning.monitor") ? <Dashboard /> : <AccessDenied what="the learning dashboard" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

function Rows({ label, rows }: { label: string; rows: [string, SmallCount][] }) {
  return (
    <dl aria-label={label} className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
      {rows.map(([name, n]) => (
        <div key={name} className="flex items-center justify-between gap-3 rounded-md border px-3 py-2">
          <dt>{name}</dt>
          <dd className="font-semibold tabular-nums">{countLabel(n)}</dd>
        </div>
      ))}
    </dl>
  );
}

function Panel({ id, title, children, href, linkText }: { id: string; title: string; children: React.ReactNode; href?: string | false; linkText?: string }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id={`${id}-heading`} className="font-semibold text-brand-navy">
        {title}
      </h2>
      {children}
      {href && (
        <Link href={href} className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2">
          {linkText}
        </Link>
      )}
    </section>
  );
}

async function Dashboard() {
  const result = await adminGet<{ data: LearningDashboardData }>("/admin/learning/dashboard");
  if (result.status === "forbidden") return <AccessDenied what="the learning dashboard" />;
  return (
    <>
      <WorkspaceHeading title="Learning dashboard" intro="The Learning Centre in counts. No learner is named here, and counts of learners from 1 to 4 show as “fewer than 5”." />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        {result.status !== "ok" ? (
          <FormMessage tone="error">The dashboard could not be loaded. Try again shortly.</FormMessage>
        ) : (
          (() => {
            const d = result.data.data;
            const v = d.courses.versions;
            return (
              <>
                <Panel id="courses" title="Courses">
                  <Rows
                    label="Courses"
                    rows={[
                      ["Listed in the catalogue", d.courses.listed],
                      ["Suspended by YTP", d.courses.suspended],
                      ["Versions being written", (v.draft ?? 0) + (v.changes_requested ?? 0)],
                      ["Versions published", v.published ?? 0],
                      ["Versions unpublished", v.unpublished ?? 0],
                      ["Versions not approved", v.rejected ?? 0],
                    ]}
                  />
                </Panel>
                <Panel id="reviews" title="Reviews" href={d.reviews.can_open && "/app/admin/learning/reviews"} linkText="Open course reviews">
                  <Rows
                    label="Reviews"
                    rows={[
                      ["Waiting for a reviewer or decision", d.reviews.waiting],
                      ["Oldest wait, in days", d.reviews.oldest_wait_days ?? 0],
                    ]}
                  />
                </Panel>
                <Panel id="providers" title="Providers" href={d.providers.can_open && "/app/admin/learning/providers"} linkText="Open learning providers">
                  <Rows
                    label="Providers"
                    rows={[
                      ["Asking to provide", d.providers.requested],
                      ["Approved", d.providers.approved],
                      ["Suspended", d.providers.suspended],
                      ["Withdrawn", d.providers.withdrawn],
                    ]}
                  />
                </Panel>
                <Panel id="cohorts" title="Cohorts">
                  <Rows
                    label="Cohorts"
                    rows={[
                      ["Draft", d.cohorts.draft],
                      ["Open", d.cohorts.open],
                      ["Closed", d.cohorts.closed],
                      ["Archived", d.cohorts.archived],
                    ]}
                  />
                </Panel>
                <Panel id="safety" title="Reports and appeals" href={d.safety.can_open && "/app/admin/learning/moderation"} linkText="Open learning moderation">
                  <Rows
                    label="Reports and appeals"
                    rows={[
                      ["Open reports", d.safety.open_reports],
                      ["Requests for review waiting", d.safety.pending_appeals],
                      ["Certificate appeals waiting", d.certificate_appeals.pending],
                    ]}
                  />
                  {d.certificate_appeals.can_open && (
                    <Link href="/app/admin/learning/certificates" className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2">
                      Open certificates
                    </Link>
                  )}
                </Panel>
                <Panel id="learners" title="Learners">
                  <p className="text-sm text-muted-foreground">{d.learners.suppression}</p>
                  <Rows
                    label="Enrolments"
                    rows={[
                      ["Learning now", d.learners.enrolments.active],
                      ["Completed", d.learners.enrolments.completed],
                      ["Left", d.learners.enrolments.withdrawn],
                      ["Access ended", d.learners.enrolments.ended],
                      ["All enrolments", d.learners.enrolments.total],
                    ]}
                  />
                  <h3 className="pt-2 text-sm font-semibold">Last 30 days</h3>
                  <Rows
                    label="Last 30 days"
                    rows={[
                      ["Enrolled", d.learners.last_30_days.enrolled],
                      ["Completed", d.learners.last_30_days.completed],
                      ["Certificates and records issued", d.learners.last_30_days.certificates_issued],
                    ]}
                  />
                  <h3 className="pt-2 text-sm font-semibold">Certificates and records</h3>
                  <Rows
                    label="Certificates and records"
                    rows={[
                      ["Valid", d.learners.certificates.valid],
                      ["Revoked", d.learners.certificates.revoked],
                    ]}
                  />
                </Panel>
              </>
            );
          })()
        )}
      </div>
    </>
  );
}
