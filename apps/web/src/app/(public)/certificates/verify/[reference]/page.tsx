import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { VerifyForm } from "@/components/certificates/verify-form";
import { FormMessage } from "@/components/forms/form-parts";
import { formatDay, KIND_LABEL, NOT_ACCREDITATION, REFERENCE_PATTERN, verifyHref, type CertificateCheck } from "@/lib/certificates";
import { publicGet } from "@/lib/opportunities";

export const metadata: Metadata = { title: "Certificate check", robots: { index: false } };

type Params = Promise<{ reference: string }>;

/** M8.8 (L6): the public answer for one reference. Only the fields L6 allows; never why a certificate was revoked. */
async function Check({ params }: { params: Params }) {
  const { reference } = await params;
  const typed = decodeURIComponent(reference);
  const result = REFERENCE_PATTERN.test(typed) ? await publicGet<{ data: CertificateCheck }>(`/public/certificates/${encodeURIComponent(typed)}`) : ({ status: "not_found" } as const);
  if (result.status === "error") {
    return <FormMessage tone="error">The check could not be made just now. Try again in a minute.</FormMessage>;
  }
  if (result.status !== "ok") {
    return (
      <section aria-labelledby="check-result" className="space-y-2 rounded-xl border p-5">
        <h2 id="check-result" className="text-lg font-semibold">
          We can&apos;t confirm this reference
        </h2>
        <p className="text-sm">Check that it was typed exactly as printed. If it still can&apos;t be confirmed, ask the holder for the certificate.</p>
      </section>
    );
  }
  const c = result.data.data;
  if (!c.available) {
    return (
      <section aria-labelledby="check-result" className="space-y-2 rounded-xl border p-5">
        <h2 id="check-result" className="text-lg font-semibold">
          This record is no longer available
        </h2>
        <p className="text-sm">
          Reference <span className="font-mono">{c.reference}</span> was issued through Youth Talent Portal, but its holder has since closed their account.
        </p>
      </section>
    );
  }
  const status =
    c.status === "valid" ? "Valid" : c.status === "revoked" ? `Revoked${c.revoked_on ? ` on ${formatDay(c.revoked_on)}` : ""}` : "Replaced by a newer reference";
  const tone = c.status === "valid" ? "border-green-700 bg-green-50 text-green-900" : "border-red-300 bg-red-50 text-red-900";
  return (
    <section aria-labelledby="check-result" className="space-y-4 rounded-xl border p-5">
      <div className="space-y-2">
        <h2 id="check-result" className="text-lg font-semibold">
          {KIND_LABEL[c.kind]}
        </h2>
        <p className={`inline-flex min-h-11 items-center rounded-md border px-3 text-sm font-semibold ${tone}`}>{status}</p>
      </div>
      <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
        <dt className="text-muted-foreground">Name</dt>
        <dd className="break-words font-medium">{c.holder_name}</dd>
        <dt className="text-muted-foreground">Course</dt>
        <dd className="break-words">
          {c.course_title} (version {c.version_no})
        </dd>
        <dt className="text-muted-foreground">Provider</dt>
        <dd className="break-words">{c.provider_name}</dd>
        <dt className="text-muted-foreground">Issued</dt>
        <dd>{formatDay(c.issued_on)} through Youth Talent Portal</dd>
        <dt className="text-muted-foreground">Reference</dt>
        <dd className="font-mono break-all">{c.reference}</dd>
      </dl>
      {c.replaced_by && (
        <p className="text-sm">
          A corrected one was issued:{" "}
          <Link href={verifyHref(c.replaced_by)} className="inline-flex min-h-11 items-center font-mono text-primary underline underline-offset-2">
            {c.replaced_by}
          </Link>
        </p>
      )}
      <p className="text-xs text-muted-foreground">{NOT_ACCREDITATION}</p>
    </section>
  );
}

export default function CertificateCheckPage({ params }: { params: Params }) {
  return (
    <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-10 sm:px-6">
      <h1 className="text-2xl font-semibold text-brand-navy">Certificate check</h1>
      <Suspense fallback={<p className="text-sm text-muted-foreground">Checking…</p>}>
        <Check params={params} />
      </Suspense>
      <details className="rounded-xl border p-4">
        <summary className="min-h-11 cursor-pointer content-center text-sm font-medium">Check another reference</summary>
        <div className="pt-3">
          <VerifyForm />
        </div>
      </details>
    </div>
  );
}
