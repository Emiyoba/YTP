import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ProjectsManager } from "@/components/talent/projects-manager";
import { requireUser } from "@/lib/auth/session";
import { getProjects } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Projects" };

export default function ProjectsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Projects />
    </Suspense>
  );
}

async function Projects() {
  await requireUser({ next: "/app/talent/profile/projects" });
  const projects = await getProjects();

  return (
    <div className="max-w-3xl space-y-10">
      <section aria-labelledby="projects-heading">
        <h2 id="projects-heading" className="mb-4 text-lg font-semibold text-brand-navy">
          Projects
        </h2>
        {projects.status === "ok" ? (
          <ProjectsManager initial={projects.data.data} limit={projects.data.limit} />
        ) : (
          <FormMessage tone="error">Your projects could not be loaded. Try again shortly.</FormMessage>
        )}
      </section>
    </div>
  );
}
