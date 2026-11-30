import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ExperienceManager } from "@/components/talent/experience-manager";
import { requireUser } from "@/lib/auth/session";
import { getExperiences } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Experience" };

export default function ExperiencePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Experience />
    </Suspense>
  );
}

async function Experience() {
  await requireUser({ next: "/app/talent/profile/experience" });
  const records = await getExperiences();
  if (records.status !== "ok") {
    return <FormMessage tone="error">Your experience could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="experience-heading" className="max-w-3xl">
      <h2 id="experience-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Experience
      </h2>
      <ExperienceManager initial={records.data.data} limit={records.data.limit} />
    </section>
  );
}
