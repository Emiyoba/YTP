"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { api, describeError } from "@/lib/api-client";
import {
  adminCertificateHref,
  API_ADMIN_CERTIFICATES,
  EVENT_LABEL,
  formatDay,
  KIND_LABEL,
  nameProblem,
  STATUS_LABEL,
  type AdminCertificate,
  type AdminCertificateRow,
} from "@/lib/certificates";
import { goTo } from "@/lib/navigation";

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background p-3 text-sm";

/** A short list of certificates, for the search result and the open appeals (L10, L11). */
export function CertificateRows({ rows, empty, label }: { rows: AdminCertificateRow[]; empty: string; label: string }) {
  if (rows.length === 0) return <p className="rounded-xl border border-dashed p-4 text-sm">{empty}</p>;
  return (
    <ul aria-label={label} className="space-y-2">
      {rows.map((r) => (
        <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card p-3">
          <div className="min-w-0 text-sm">
            <p className="font-medium break-words">
              {r.course_title} (version {r.version_no})
            </p>
            <p className="break-words text-muted-foreground">
              {r.holder_name ?? "Closed account"} · {r.provider_name} · <span className="font-mono">{r.reference}</span>
            </p>
          </div>
          <div className="flex items-center gap-2">
            <Badge variant={r.status === "valid" ? "default" : "secondary"}>{STATUS_LABEL[r.status]}</Badge>
            <Link href={adminCertificateHref(r.id)} className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2" aria-label={`Open ${r.reference}`}>
              Open
            </Link>
          </div>
        </li>
      ))}
    </ul>
  );
}

/** One certificate for staff: details, history and the moves allowed now. Every move reloads the page. */
export function AdminCertificateView({ certificate: c }: { certificate: AdminCertificate }) {
  const [open, setOpen] = useState<"revoke" | "reissue" | "decide" | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function send(path: string, body: object, next: string) {
    setBusy(true);
    setError(null);
    try {
      await api.post(`${API_ADMIN_CERTIFICATES}/${c.id}/${path}`, body);
      goTo(next);
    } catch (err) {
      setError(describeError(err));
      setBusy(false);
    }
  }

  function reasonOf(form: HTMLFormElement): string | null {
    const reason = String(new FormData(form).get("reason") ?? "").trim();
    if (reason.length < 10) {
      setError("Give a reason of at least 10 characters.");
      return null;
    }
    return reason;
  }

  return (
    <div className="space-y-6">
      <section aria-labelledby="certificate-details" className="space-y-3 rounded-xl border bg-card p-4">
        <div className="flex flex-wrap items-center gap-2">
          <h2 id="certificate-details" className="text-lg font-semibold text-brand-navy">
            {KIND_LABEL[c.kind]}
          </h2>
          <Badge variant={c.status === "valid" ? "default" : "secondary"}>{STATUS_LABEL[c.status]}</Badge>
        </div>
        <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
          <dt className="text-muted-foreground">Name</dt>
          <dd className="break-words">{c.holder_name ?? "Closed account (no name kept)"}</dd>
          <dt className="text-muted-foreground">Course</dt>
          <dd className="break-words">
            {c.course_title}, version {c.version_no}, by {c.provider_name}
          </dd>
          <dt className="text-muted-foreground">Issued</dt>
          <dd>{formatDay(c.issued_at)}</dd>
          <dt className="text-muted-foreground">Reference</dt>
          <dd className="font-mono break-all">{c.reference}</dd>
          {c.revocation_reason && (
            <>
              <dt className="text-muted-foreground">Revoked</dt>
              <dd className="break-words">
                {c.revoked_at ? `${formatDay(c.revoked_at)}: ` : ""}
                {c.revocation_reason}
              </dd>
            </>
          )}
        </dl>
        {c.replaces && (
          <p className="text-sm">
            Replaces <Link href={adminCertificateHref(c.replaces.id)} className="font-mono text-primary underline underline-offset-2">{c.replaces.reference}</Link>
          </p>
        )}
        {c.replaced_by && (
          <p className="text-sm">
            Replaced by <Link href={adminCertificateHref(c.replaced_by.id)} className="font-mono text-primary underline underline-offset-2">{c.replaced_by.reference}</Link>
          </p>
        )}
      </section>

      {c.appeal && (
        <section aria-labelledby="certificate-appeal" className="space-y-2 rounded-xl border p-4 text-sm">
          <h2 id="certificate-appeal" className="text-lg font-semibold text-brand-navy">
            Appeal
          </h2>
          <p className="break-words">{c.appeal.text}</p>
          {c.appeal.outcome ? (
            <p className="break-words">
              Decided: {c.appeal.outcome === "restored" ? "restored" : "kept revoked"}. {c.appeal.reason}
            </p>
          ) : (
            <p className="text-muted-foreground">{c.can_decide ? "Waiting for a decision." : "Waiting for a decision by a different administrator: you revoked this one."}</p>
          )}
        </section>
      )}

      {error && <FormMessage tone="error">{error}</FormMessage>}

      <div className="flex flex-wrap gap-2">
        {c.status === "valid" && c.holder_name && (
          <>
            <Button type="button" variant="outline" className="min-h-11" aria-expanded={open === "reissue"} onClick={() => setOpen(open === "reissue" ? null : "reissue")}>
              Reissue with a correction
            </Button>
            <Button type="button" variant="outline" className="min-h-11 border-red-300 text-red-800 hover:bg-red-50 hover:text-red-900" aria-expanded={open === "revoke"} onClick={() => setOpen(open === "revoke" ? null : "revoke")}>
              Revoke
            </Button>
          </>
        )}
        {c.can_decide && (
          <Button type="button" className="min-h-11" aria-expanded={open === "decide"} onClick={() => setOpen(open === "decide" ? null : "decide")}>
            Decide the appeal
          </Button>
        )}
      </div>

      {open === "revoke" && (
        <form
          aria-label="Revoke this certificate"
          className="space-y-2 rounded-xl border p-4"
          noValidate
          onSubmit={(e: FormEvent<HTMLFormElement>) => {
            e.preventDefault();
            const reason = reasonOf(e.currentTarget);
            if (reason) void send("revoke", { reason }, adminCertificateHref(c.id));
          }}
        >
          <Label htmlFor="revoke-reason">Reason (the holder sees it)</Label>
          <textarea id="revoke-reason" name="reason" maxLength={1000} rows={3} className={area} />
          <p className="text-sm text-muted-foreground">It comes off the holder&apos;s profile. The public check shows &ldquo;Revoked&rdquo; and the date, never the reason.</p>
          <Button type="submit" className="min-h-11" disabled={busy}>
            {busy ? "Revoking…" : "Revoke it"}
          </Button>
        </form>
      )}

      {open === "reissue" && (
        <form
          aria-label="Reissue this certificate"
          className="space-y-3 rounded-xl border p-4"
          noValidate
          onSubmit={(e: FormEvent<HTMLFormElement>) => {
            e.preventDefault();
            const name = String(new FormData(e.currentTarget).get("name") ?? "");
            const problem = nameProblem(name);
            if (problem) {
              setError(problem);
              return;
            }
            const reason = reasonOf(e.currentTarget);
            if (!reason) return;
            setBusy(true);
            setError(null);
            api
              .post<{ data: AdminCertificate }>(`${API_ADMIN_CERTIFICATES}/${c.id}/reissue`, { name: name.trim().replace(/\s+/g, " "), reason })
              .then(({ data }) => goTo(adminCertificateHref(data.id)))
              .catch((err: unknown) => {
                setError(describeError(err));
                setBusy(false);
              });
          }}
        >
          <div className="space-y-1">
            <Label htmlFor="reissue-name">Corrected name to print</Label>
            <input id="reissue-name" name="name" defaultValue={c.holder_name ?? ""} maxLength={120} className={input} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="reissue-reason">What was corrected</Label>
            <textarea id="reissue-reason" name="reason" maxLength={1000} rows={2} className={area} />
          </div>
          <p className="text-sm text-muted-foreground">The new one gets a new reference; this one will show &ldquo;Replaced&rdquo;.</p>
          <Button type="submit" className="min-h-11" disabled={busy}>
            {busy ? "Reissuing…" : "Reissue it"}
          </Button>
        </form>
      )}

      {open === "decide" && (
        <form
          aria-label="Decision on the appeal"
          className="space-y-3 rounded-xl border p-4"
          noValidate
          onSubmit={(e: FormEvent<HTMLFormElement>) => {
            e.preventDefault();
            const outcome = String(new FormData(e.currentTarget).get("outcome") ?? "");
            if (outcome !== "restored" && outcome !== "kept") {
              setError("Choose restore or keep revoked.");
              return;
            }
            const reason = reasonOf(e.currentTarget);
            if (reason) void send("appeal", { outcome, reason }, adminCertificateHref(c.id));
          }}
        >
          <fieldset className="space-y-1">
            <legend className="text-sm font-medium">Outcome</legend>
            <label className="flex min-h-11 items-center gap-2 text-sm">
              <input type="radio" name="outcome" value="restored" className="size-5" /> Restore it (valid again, same reference)
            </label>
            <label className="flex min-h-11 items-center gap-2 text-sm">
              <input type="radio" name="outcome" value="kept" className="size-5" /> Keep it revoked
            </label>
          </fieldset>
          <div className="space-y-1">
            <Label htmlFor="decide-reason">Reason (the holder sees it)</Label>
            <textarea id="decide-reason" name="reason" maxLength={1000} rows={3} className={area} />
          </div>
          <Button type="submit" className="min-h-11" disabled={busy}>
            {busy ? "Saving…" : "Save the decision"}
          </Button>
        </form>
      )}

      <section aria-labelledby="certificate-history" className="space-y-2">
        <h2 id="certificate-history" className="text-lg font-semibold text-brand-navy">
          History
        </h2>
        <ol className="space-y-1 text-sm">
          {c.events.map((e, i) => (
            <li key={i} className="break-words">
              {formatDay(e.at)}: {EVENT_LABEL[e.event] ?? e.event}
              {e.by_me ? " (you)" : ""}
              {e.reason ? `: ${e.reason}` : ""}
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
