"use client";

import { useId, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import { REPORT_REASON_LABEL, type ReportReason, type ReportTarget } from "@/lib/mentorship";

const select = "h-11 w-full rounded-md border bg-background px-3 text-sm";

/**
 * "Report" for anything in mentorship (M7.9a, T2, T3): a reason, optional details, and, where a person is
 * concerned, "Also block this person". The reported person is never told who reported (T4). Nothing is fetched
 * until the person sends the report.
 */
export function ReportButton({
  targetType,
  targetId,
  what,
  blockName,
  onBlocked,
}: {
  targetType: ReportTarget;
  targetId: string;
  /** Plain words for what is reported, for example "this message" or "Jane's mentor profile". */
  what: string;
  /** The person who would be blocked; leave out where no person is concerned. */
  blockName?: string;
  onBlocked?: () => void;
}) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState<ReportReason>("unsafe");
  const [details, setDetails] = useState("");
  const [alsoBlock, setAlsoBlock] = useState(false);
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setResult(null);
    try {
      const res = await api.post<{ data: { blocked: boolean } }>("/mentorship/reports", {
        target_type: targetType,
        target_id: targetId,
        reason,
        details: details.trim() || null,
        also_block: blockName ? alsoBlock : false,
      });
      setOpen(false);
      setDetails("");
      setResult({
        tone: "success",
        text: res.data.blocked
          ? `Thank you. The YTP safeguarding team will look at your report, and you have blocked ${blockName}. They are not told who reported them.`
          : "Thank you. The YTP safeguarding team will look at your report. Nobody you reported is told who reported them.",
      });
      if (res.data.blocked) onBlocked?.();
    } catch (err) {
      const text = err instanceof ApiError && err.status === 422 ? (err.field("report") ?? err.field("details") ?? "Please check the form.") : describeError(err);
      setResult({ tone: "error", text });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-2">
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      {!open ? (
        <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(true)}>
          Report {what}
        </Button>
      ) : (
        <form aria-label={`Send a report about ${what}`} onSubmit={submit} className="space-y-3 rounded-lg border p-4 text-sm">
          <p className="text-muted-foreground">If someone is in immediate danger, contact the police or emergency services first.</p>
          <div className="space-y-1">
            <label htmlFor={`${id}-reason`} className="font-medium">
              Reason
            </label>
            <select id={`${id}-reason`} className={select} value={reason} onChange={(e) => setReason(e.target.value as ReportReason)}>
              {(Object.keys(REPORT_REASON_LABEL) as ReportReason[]).map((r) => (
                <option key={r} value={r}>
                  {REPORT_REASON_LABEL[r]}
                </option>
              ))}
            </select>
          </div>
          <div className="space-y-1">
            <label htmlFor={`${id}-details`} className="font-medium">
              What happened (optional)
            </label>
            <textarea id={`${id}-details`} className="min-h-24 w-full rounded-md border bg-background p-3" maxLength={2000} value={details} onChange={(e) => setDetails(e.target.value)} />
          </div>
          {blockName && (
            <label className="flex min-h-11 items-center gap-3">
              <input type="checkbox" className="size-5" checked={alsoBlock} onChange={(e) => setAlsoBlock(e.target.checked)} />
              Also block {blockName}
            </label>
          )}
          <div className="flex flex-wrap gap-3">
            <Button type="submit" className="min-h-11" disabled={pending}>
              Send report
            </Button>
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setOpen(false)}>
              Cancel report
            </Button>
          </div>
        </form>
      )}
    </div>
  );
}
