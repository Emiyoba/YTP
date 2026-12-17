"use client";

import { AwardIcon } from "lucide-react";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { publicApiBaseUrl } from "@/lib/api";
import { api, describeError } from "@/lib/api-client";
import {
  API_CERTIFICATES,
  certificatePdfPath,
  formatDay,
  KIND_LABEL,
  KIND_SHORT,
  nameProblem,
  NOT_ACCREDITATION,
  STATUS_LABEL,
  verifyHref,
  type Certificate,
  type CertificateKind,
} from "@/lib/certificates";
import { API_ENROLMENTS } from "@/lib/enrolments";
import { goTo } from "@/lib/navigation";

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const link = "inline-flex min-h-11 items-center gap-2 text-sm text-primary underline underline-offset-2";

/**
 * M8.8 (L1, L3, L12): in the learning view of a completed course, the form to get the certificate or record, or the
 * one already issued. Every change reloads the page (`reload`), so the server stays the one source.
 */
export function CertificatePanel({
  enrolmentId,
  certificate,
  canGet,
  defaultName,
  reload,
}: {
  enrolmentId: string;
  certificate: Certificate | null;
  canGet: CertificateKind | null;
  defaultName: string;
  reload: string;
}) {
  if (certificate) return <CertificateCard certificate={certificate} reload={reload} headingLevel={2} />;
  if (!canGet) return null;
  return <GetCertificate enrolmentId={enrolmentId} kind={canGet} defaultName={defaultName} reload={reload} />;
}

function GetCertificate({ enrolmentId, kind, defaultName, reload }: { enrolmentId: string; kind: CertificateKind; defaultName: string; reload: string }) {
  const [name, setName] = useState(defaultName);
  const [confirming, setConfirming] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const title = kind === "certificate" ? "Your certificate" : "Your record of completion";
  const action = kind === "certificate" ? "Get your certificate" : "Get your record of completion";

  function check(e: FormEvent) {
    e.preventDefault();
    const p = nameProblem(name);
    setProblem(p);
    if (!p) setConfirming(true);
  }

  async function issue() {
    setBusy(true);
    setError(null);
    try {
      await api.post(`${API_ENROLMENTS}/${enrolmentId}/certificate`, { name: name.trim().replace(/\s+/g, " ") });
      goTo(reload);
    } catch (err) {
      setError(describeError(err));
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="certificate-heading" className="space-y-3 rounded-xl border bg-card p-4">
      <h2 id="certificate-heading" className="flex items-center gap-2 text-lg font-semibold text-brand-navy">
        <AwardIcon className="size-5" aria-hidden="true" />
        {title}
      </h2>
      <p className="text-sm">
        You completed this course, so you can get a {KIND_SHORT[kind]}. Check the name to print on it first: it can&apos;t be changed afterwards.
      </p>
      <form aria-label={action} onSubmit={check} className="space-y-3" noValidate>
        <div className="space-y-1">
          <Label htmlFor="certificate-name">Name to print</Label>
          <input
            id="certificate-name"
            value={name}
            onChange={(e) => {
              setName(e.target.value);
              setConfirming(false);
            }}
            maxLength={120}
            autoComplete="name"
            aria-invalid={problem ? true : undefined}
            aria-describedby="certificate-name-hint"
            className={input}
          />
          <p id="certificate-name-hint" className={problem ? "text-sm text-red-800" : "text-sm text-muted-foreground"}>
            {problem ?? "As you want it on the certificate. Letters, spaces, hyphens, apostrophes and full stops."}
          </p>
        </div>
        {confirming ? (
          <div role="alertdialog" aria-labelledby="certificate-confirm" className="space-y-2 rounded-lg border p-3">
            <p id="certificate-confirm" className="text-sm font-medium">
              Print &ldquo;{name.trim().replace(/\s+/g, " ")}&rdquo; on your {KIND_SHORT[kind]}? You can&apos;t change it afterwards.
            </p>
            <div className="flex flex-wrap gap-2">
              <Button type="button" className="min-h-11" disabled={busy} onClick={() => void issue()}>
                {busy ? "Issuing…" : "Yes, issue it"}
              </Button>
              <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => setConfirming(false)}>
                Change the name
              </Button>
            </div>
          </div>
        ) : (
          <Button type="submit" className="min-h-11">
            {action}
          </Button>
        )}
      </form>
      {error && <FormMessage tone="error">{error}</FormMessage>}
      <p className="text-xs text-muted-foreground">{NOT_ACCREDITATION}</p>
    </section>
  );
}

/** One certificate or record with its status, any revocation and appeal, and the holder's actions (L7, L8, L11). */
export function CertificateCard({ certificate: c, reload, headingLevel = 3 }: { certificate: Certificate; reload: string; headingLevel?: 2 | 3 }) {
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [appealing, setAppealing] = useState(false);
  const [text, setText] = useState("");
  const Heading = headingLevel === 2 ? "h2" : "h3";
  const headingId = `certificate-${c.id}`;

  async function act(key: string, work: () => Promise<unknown>) {
    setBusy(key);
    setError(null);
    try {
      await work();
      goTo(reload);
    } catch (err) {
      setError(describeError(err));
      setBusy(null);
    }
  }

  async function download() {
    setBusy("pdf");
    setError(null);
    try {
      const res = await fetch(`${publicApiBaseUrl()}${certificatePdfPath(c.id)}`, { credentials: "include" });
      if (!res.ok) throw new Error("The PDF could not be made. Try again shortly.");
      const url = URL.createObjectURL(await res.blob());
      const a = document.createElement("a");
      a.href = url;
      a.download = `ytp-${c.kind}-${c.reference.slice(4, 8).toLowerCase()}.pdf`;
      a.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      setError(describeError(err));
    } finally {
      setBusy(null);
    }
  }

  return (
    <section aria-labelledby={headingId} className="space-y-3 rounded-xl border bg-card p-4">
      <div className="flex flex-wrap items-center gap-2">
        <Heading id={headingId} className="flex items-center gap-2 font-semibold break-words text-brand-navy">
          <AwardIcon className="size-5 shrink-0" aria-hidden="true" />
          {KIND_LABEL[c.kind]}: {c.course_title}
        </Heading>
        <Badge variant={c.status === "valid" ? "default" : "secondary"}>{STATUS_LABEL[c.status]}</Badge>
      </div>
      <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
        <dt className="text-muted-foreground">Name</dt>
        <dd className="break-words">{c.holder_name}</dd>
        <dt className="text-muted-foreground">Course</dt>
        <dd className="break-words">
          {c.course_title}, version {c.version_no}, by {c.provider_name}
        </dd>
        <dt className="text-muted-foreground">Issued</dt>
        <dd>{formatDay(c.issued_at)}</dd>
        <dt className="text-muted-foreground">Reference</dt>
        <dd className="font-mono break-all">{c.reference}</dd>
      </dl>

      {c.status === "revoked" && (
        <div className="space-y-1 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900">
          <p className="font-medium">YTP revoked this {KIND_SHORT[c.kind]}{c.revoked_at ? ` on ${formatDay(c.revoked_at)}` : ""}.</p>
          <p className="break-words">Reason: {c.revocation_reason}</p>
        </div>
      )}
      {c.appeal && (
        <div className="space-y-1 rounded-lg border p-3 text-sm">
          <p className="font-medium">
            {c.appeal.outcome === null
              ? "You appealed. A different YTP administrator will decide."
              : c.appeal.outcome === "restored"
                ? "Your appeal was upheld: the certificate is valid again."
                : "Your appeal was not upheld: it stays revoked."}
          </p>
          <p className="break-words text-muted-foreground">Your appeal: {c.appeal.text}</p>
          {c.appeal.reason && <p className="break-words">Decision: {c.appeal.reason}</p>}
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {c.status === "valid" && (
          <Button type="button" className="min-h-11" disabled={busy !== null} onClick={() => void download()} aria-label={`Download the PDF: ${c.course_title}`}>
            {busy === "pdf" ? "Making the PDF…" : "Download the PDF"}
          </Button>
        )}
        {c.status === "valid" && !c.on_profile && (
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={busy !== null}
            onClick={() => void act("profile", () => api.post(`${API_CERTIFICATES}/${c.id}/profile`))}
            aria-label={`Add to my profile: ${c.course_title}`}
          >
            {busy === "profile" ? "Adding…" : "Add to my profile"}
          </Button>
        )}
        {c.status === "valid" && c.on_profile && <p className="inline-flex min-h-11 items-center text-sm">On your profile, as &ldquo;Issued through YTP, verifiable&rdquo;.</p>}
        {/* A plain link: the public page, as anyone checking it sees it. */}
        <a href={verifyHref(c.reference)} className={link} target="_blank" rel="noopener" aria-label={`Check it on the verification page: ${c.course_title} (opens in a new tab)`}>
          Check it on the verification page
        </a>
        {c.can_appeal && !appealing && (
          <Button type="button" variant="outline" className="min-h-11" onClick={() => setAppealing(true)}>
            Appeal this decision
          </Button>
        )}
      </div>

      {c.can_appeal && appealing && (
        <form
          aria-label={`Appeal against the revocation of ${c.course_title}`}
          className="space-y-2"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            if (text.trim().length < 10) {
              setError("Write at least 10 characters.");
              return;
            }
            void act("appeal", () => api.post(`${API_CERTIFICATES}/${c.id}/appeal`, { text: text.trim() }));
          }}
        >
          <Label htmlFor={`appeal-${c.id}`}>Why the decision should change</Label>
          <textarea id={`appeal-${c.id}`} value={text} onChange={(e) => setText(e.target.value)} maxLength={1000} rows={4} className="w-full rounded-md border bg-background p-3 text-sm" />
          <p className="text-sm text-muted-foreground">You can appeal once. A different YTP administrator decides.</p>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={busy !== null}>
              {busy === "appeal" ? "Sending…" : "Send the appeal"}
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setAppealing(false)}>
              Cancel
            </Button>
          </div>
        </form>
      )}

      {error && <FormMessage tone="error">{error}</FormMessage>}
      <p className="text-xs text-muted-foreground">{NOT_ACCREDITATION}</p>
    </section>
  );
}

/** M8.8 (L12): My learning's "Certificates and records" region. */
export function MyCertificates({ certificates }: { certificates: Certificate[] }) {
  if (certificates.length === 0) return null;
  return (
    <section aria-labelledby="my-certificates" className="space-y-3">
      <h2 id="my-certificates" className="text-lg font-semibold text-brand-navy">
        Certificates and records
      </h2>
      {certificates.map((c) => (
        <CertificateCard key={c.id} certificate={c} reload="/app/learning/my" />
      ))}
    </section>
  );
}
