import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";

import { VerifyForm } from "@/components/certificates/verify-form";
import { REFERENCE_PATTERN, verifyHref } from "@/lib/certificates";

export const metadata: Metadata = { title: "Check a certificate", robots: { index: false } };

type Search = Promise<{ reference?: string | string[] }>;

/** M8.8 (L6): typing a reference goes to its own address. */
async function Redirector({ searchParams }: { searchParams: Search }) {
  const { reference } = await searchParams;
  const typed = typeof reference === "string" ? reference.trim() : "";
  if (typed !== "" && REFERENCE_PATTERN.test(typed)) redirect(verifyHref(typed));
  return typed !== "" ? <p className="text-sm text-red-800">We can&apos;t confirm this reference.</p> : null;
}

export default function VerifyPage({ searchParams }: { searchParams: Search }) {
  return (
    <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-10 sm:px-6">
      <header className="space-y-2">
        <h1 className="text-2xl font-semibold text-brand-navy">Check a certificate</h1>
        <p className="text-sm text-muted-foreground">
          Certificates and records of completion issued through Youth Talent Portal each have a reference. Enter it to see whether it is valid.
        </p>
      </header>
      <Suspense fallback={null}>
        <Redirector searchParams={searchParams} />
      </Suspense>
      <VerifyForm />
    </div>
  );
}
