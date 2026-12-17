"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { describeError } from "@/lib/api-client";
import { COUNT_LABEL, showCount, STATUS_LABEL, type CohortReport, type ReportCounts } from "@/lib/cohorts";
import { publicApiBaseUrl } from "@/lib/api";

const COHORT_COLUMNS: (keyof ReportCounts)[] = ["invited", "joined", "started", "completed", "certificates"];
const COURSE_COLUMNS: (keyof ReportCounts)[] = ["joined", "started", "completed", "certificates"];

function Cells({ counts, columns }: { counts: ReportCounts; columns: (keyof ReportCounts)[] }) {
  return (
    <>
      {columns.map((k) => (
        <td key={k} className="py-2 pr-4 text-right tabular-nums">
          {showCount(counts[k])}
        </td>
      ))}
    </>
  );
}

/** S12: counts only; 1 to 4 show as "Fewer than 5", and a total that would give one away is not shown. */
export function CohortReportTables({ report, showOrganisation = false }: { report: CohortReport; showOrganisation?: boolean }) {
  if (report.cohorts.length === 0) return <p className="text-sm text-muted-foreground">No cohorts to report on yet.</p>;
  const head = (columns: (keyof ReportCounts)[], first: string[]) => (
    <thead>
      <tr className="border-b">
        {first.map((f) => (
          <th key={f} scope="col" className="py-2 pr-4 text-left font-medium">
            {f}
          </th>
        ))}
        {columns.map((k) => (
          <th key={k} scope="col" className="py-2 pr-4 text-right font-medium">
            {COUNT_LABEL[k]}
          </th>
        ))}
      </tr>
    </thead>
  );

  return (
    <div className="space-y-8">
      <div role="region" aria-label="Counts by cohort" tabIndex={0} className="overflow-x-auto focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none">
        <table className="w-full text-sm">
          <caption className="mb-2 text-left text-base font-semibold text-brand-navy">By cohort</caption>
          {head(COHORT_COLUMNS, showOrganisation ? ["Cohort", "Organisation", "Status"] : ["Cohort", "Status"])}
          <tbody>
            {report.cohorts.map((c) => (
              <tr key={c.id} className="border-b last:border-0">
                <th scope="row" className="py-2 pr-4 text-left font-normal">
                  {c.name}
                  {c.sponsored && <span className="block text-xs text-muted-foreground">Sponsored</span>}
                </th>
                {showOrganisation && <td className="py-2 pr-4">{c.organisation}</td>}
                <td className="py-2 pr-4">{STATUS_LABEL[c.status]}</td>
                <Cells counts={c.counts} columns={COHORT_COLUMNS} />
              </tr>
            ))}
            <tr className="border-t-2 font-medium">
              <th scope="row" className="py-2 pr-4 text-left" colSpan={showOrganisation ? 3 : 2}>
                All cohorts
              </th>
              <Cells counts={report.totals} columns={COHORT_COLUMNS} />
            </tr>
          </tbody>
        </table>
      </div>
      <div role="region" aria-label="Counts by course" tabIndex={0} className="overflow-x-auto focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none">
        <table className="w-full text-sm">
          <caption className="mb-2 text-left text-base font-semibold text-brand-navy">By course</caption>
          {head(COURSE_COLUMNS, ["Cohort", "Course"])}
          <tbody>
            {report.courses.map((c) => (
              <tr key={`${c.cohort_id}-${c.course_id}`} className="border-b last:border-0">
                <td className="py-2 pr-4">{c.cohort}</td>
                <th scope="row" className="py-2 pr-4 text-left font-normal">
                  {c.title}
                </th>
                <Cells counts={c.counts} columns={COURSE_COLUMNS} />
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-muted-foreground">
        Numbers from 1 to 4 show as &ldquo;Fewer than 5&rdquo;, and a total that would let someone work one out is not shown, so no learner can be picked out.
      </p>
    </div>
  );
}

/** The same counts as a CSV file, fetched with the person's session. */
export function CohortReportDownload({ path, filename }: { path: string; filename: string }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function download() {
    setBusy(true);
    setError(null);
    try {
      const res = await fetch(`${publicApiBaseUrl()}${path}`, { credentials: "include", headers: { Accept: "text/csv" } });
      if (!res.ok) throw new Error("The report could not be downloaded.");
      const url = URL.createObjectURL(await res.blob());
      const a = document.createElement("a");
      a.href = url;
      a.download = filename;
      a.click();
      URL.revokeObjectURL(url);
    } catch (e) {
      setError(e instanceof Error && e.message.startsWith("The report") ? e.message : describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2">
      <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={download}>
        {busy ? "Preparing…" : "Download as CSV"}
      </Button>
      {error && <FormMessage tone="error">{error}</FormMessage>}
    </div>
  );
}
