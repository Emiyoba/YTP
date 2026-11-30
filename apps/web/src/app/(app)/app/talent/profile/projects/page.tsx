import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LinksManager } from "@/components/talent/links-manager";
import { ProjectsManager } from "@/components/talent/projects-manager";
import { requireUser } from "@/lib/auth/session";
import { getLinks, getProjects } from "@/lib/talent-data";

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
  const [projects, links] = await Promise.all([getProjects(), getLinks()]);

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

      {/* Links: a separate section, not mixed into project records (D-084). */}
      <section aria-labelledby="links-heading">
        <h2 id="links-heading" className="mb-4 text-lg font-semibold text-brand-navy">
          Links
        </h2>
        {links.status === "ok" ? (
          <LinksManager initial={links.data.data} limit={links.data.limit} />
        ) : (
          <FormMessage tone="error">Your links could not be loaded. Try again shortly.</FormMessage>
        )}
      </section>
    </div>
  );
}
