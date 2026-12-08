import type { Metadata } from "next";
import { Suspense } from "react";

import { UnsubscribeButton } from "@/components/opportunities/unsubscribe-button";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Stop job alert emails", robots: { index: false } };

/**
 * The one-click unsubscribe from job alert emails (M3.9.1, D-128 J3). Opening the link changes
 * nothing (mail scanners open links); the button does. No sign-in needed.
 */
async function Unsubscribe({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const token = first((await searchParams).token) ?? "";
  return (
    <div className="mx-auto w-full max-w-xl space-y-4 px-4 py-12 sm:px-6">
      <h1 className="text-2xl font-semibold text-brand-navy">Stop job alert emails</h1>
      <p>This stops emails about job alerts and recommended opportunities. They will still appear in your notifications on the Youth Talent Portal. You can turn emails on again in Jobs &amp; Internships, Job alerts.</p>
      {/^[A-Za-z0-9]{40,64}$/.test(token) ? (
        <UnsubscribeButton token={token} />
      ) : (
        <p role="alert">This link is not complete. Open it again from the email, or sign in and turn emails off in Job alerts.</p>
      )}
    </div>
  );
}

export default function UnsubscribePage(props: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-xl px-4 py-12 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <Unsubscribe {...props} />
    </Suspense>
  );
}
