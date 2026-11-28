import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LanguagesManager } from "@/components/talent/languages-manager";
import { requireUser } from "@/lib/auth/session";
import { getProfileLanguages, getReference } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Languages" };

export default function LanguagesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Languages />
    </Suspense>
  );
}

async function Languages() {
  await requireUser({ next: "/app/talent/profile/languages" });
  const [entries, languages] = await Promise.all([getProfileLanguages(), getReference("languages")]);
  if (entries.status !== "ok" || languages.status !== "ok") {
    return <FormMessage tone="error">Your languages could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="languages-heading" className="max-w-3xl">
      <h2 id="languages-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Languages
      </h2>
      <LanguagesManager initial={entries.data.data} languages={languages.data.data} limit={entries.data.limit} />
    </section>
  );
}
