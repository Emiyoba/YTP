import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorAffiliations } from "@/components/mentorship/mentor-affiliations";
import { adminGet } from "@/lib/auth/admin-data";
import type { MyAffiliation } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Organisations" };

/** Mentor workspace, organisations the mentor mentors for (U5; content from M7.3). */
export default function MentorOrganisationsPage() {
  return (
    <MentorPage path="/app/mentor/organisations" title="Organisations" intro="Organisations that invited you to mentor on their behalf.">
      <OrganisationsLoader />
    </MentorPage>
  );
}

async function OrganisationsLoader() {
  const affiliations = await adminGet<{ data: MyAffiliation[]; limits: { per_mentor: number } }>("/mentorship/affiliations");
  if (affiliations.status !== "ok") return <MentorLoadError what="Your organisations" />;
  return <MentorAffiliations initial={affiliations.data.data} limit={affiliations.data.limits.per_mentor} />;
}
