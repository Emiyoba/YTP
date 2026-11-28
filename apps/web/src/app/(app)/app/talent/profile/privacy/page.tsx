import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { PrivacySettings } from "@/components/talent/privacy-settings";
import { requireUser } from "@/lib/auth/session";
import { getConsents, getPrivacy } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Privacy" };

export default function PrivacyPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Privacy />
    </Suspense>
  );
}

async function Privacy() {
  await requireUser({ next: "/app/talent/profile/privacy" });
  const [state, history] = await Promise.all([getPrivacy(), getConsents()]);
  if (state.status !== "ok" || history.status !== "ok") {
    return <FormMessage tone="error">Your privacy settings could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="privacy-heading" className="max-w-3xl">
      <h2 id="privacy-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Privacy
      </h2>
      <PrivacySettings state={state.data} history={history.data.data} />
    </section>
  );
}
