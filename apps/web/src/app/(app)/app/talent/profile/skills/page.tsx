import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { SkillsManager } from "@/components/talent/skills-manager";
import { requireUser } from "@/lib/auth/session";
import { getSkills } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Skills" };

export default function SkillsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Skills />
    </Suspense>
  );
}

async function Skills() {
  await requireUser({ next: "/app/talent/profile/skills" });
  const skills = await getSkills();
  if (skills.status !== "ok") {
    return <FormMessage tone="error">Your skills could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="skills-heading" className="max-w-3xl">
      <h2 id="skills-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Skills
      </h2>
      <SkillsManager initial={skills.data.data} limit={skills.data.limit} topLimit={skills.data.top_limit} />
    </section>
  );
}
