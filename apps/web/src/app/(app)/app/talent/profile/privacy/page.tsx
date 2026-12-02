import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { PrivacySettings } from "@/components/talent/privacy-settings";
import { DataDownload, RegistryAccessHistory } from "@/components/talent/registry-access-history";
import { requireUser } from "@/lib/auth/session";
import { getConsents, getMyRegistryAccess, getPrivacy } from "@/lib/talent-data";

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
  const [state, history, access] = await Promise.all([getPrivacy(), getConsents(), getMyRegistryAccess()]);
  if (state.status !== "ok" || history.status !== "ok") {
    return <FormMessage tone="error">Your privacy settings could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="privacy-heading" className="max-w-3xl">
      <h2 id="privacy-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Privacy
      </h2>
      <PrivacySettings state={state.data} history={history.data.data} />
      <div className="mt-6 space-y-6">
        {access.status === "ok" ? (
          <RegistryAccessHistory entries={access.data.data} total={access.data.meta.total} />
        ) : (
          <FormMessage tone="error">Your access history could not be loaded. Try again shortly.</FormMessage>
        )}
        <DataDownload />
      </div>
    </section>
  );
}
