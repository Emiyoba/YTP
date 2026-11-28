import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { EducationManager } from "@/components/talent/education-manager";
import { requireUser } from "@/lib/auth/session";
import { getCountries, getEducation } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Education" };

export default function EducationPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Education />
    </Suspense>
  );
}

async function Education() {
  await requireUser({ next: "/app/talent/profile/education" });
  const [records, countries] = await Promise.all([getEducation(), getCountries()]);
  if (records.status !== "ok" || countries.status !== "ok") {
    return <FormMessage tone="error">Your education could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="education-heading" className="max-w-3xl">
      <h2 id="education-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Education
      </h2>
      <EducationManager initial={records.data.data} countries={countries.data.data} limit={records.data.limit} />
    </section>
  );
}
