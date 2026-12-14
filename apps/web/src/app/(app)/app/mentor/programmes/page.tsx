import type { Metadata } from "next";

import { DEFAULT_ZONE, MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorProgrammes } from "@/components/mentorship/mentorship-programmes";
import { adminGet } from "@/lib/auth/admin-data";
import type { ProgrammeInvitation, ProgrammeOffer } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Programmes" };

/** Mentor workspace, programme invitations, offers and announcements (U5; content from M7.7a, M7.8b). */
export default function MentorProgrammesPage() {
  return (
    <MentorPage path="/app/mentor/programmes" title="Programmes" intro="Organisations' mentoring programmes you are invited to or take part in.">
      <ProgrammesLoader />
    </MentorPage>
  );
}

async function ProgrammesLoader() {
  const [programmes, zone] = await Promise.all([
    adminGet<{ data: { invitations: ProgrammeInvitation[]; offers: ProgrammeOffer[] } }>("/mentorship/programme-mentoring"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);
  if (programmes.status !== "ok") return <MentorLoadError what="Your programmes" />;
  return <MentorProgrammes initial={programmes.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : DEFAULT_ZONE} />;
}
