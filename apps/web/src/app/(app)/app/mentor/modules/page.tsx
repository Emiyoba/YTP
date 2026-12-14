import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { ModuleBuilder } from "@/components/mentorship/mentorship-modules";
import { adminGet } from "@/lib/auth/admin-data";
import type { MentorshipModule, ModulesMeta } from "@/lib/mentorship";

export const metadata: Metadata = { title: "My modules" };

/** Mentor workspace, the mentor's modules (U5; content from M7.6b). */
export default function MentorModulesPage() {
  return (
    <MentorPage path="/app/mentor/modules" title="My modules" intro="Step-by-step modules you build once and assign to mentees.">
      <ModulesLoader />
    </MentorPage>
  );
}

async function ModulesLoader() {
  const modules = await adminGet<{ data: MentorshipModule[]; meta: ModulesMeta }>("/mentorship/modules");
  if (modules.status !== "ok") return <MentorLoadError what="Your modules" />;
  return <ModuleBuilder initial={modules.data.data} meta={modules.data.meta} />;
}
