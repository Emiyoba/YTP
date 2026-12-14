import type { Metadata } from "next";

import { DEFAULT_ZONE, MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { GroupSessions } from "@/components/mentorship/mentorship-tools";
import { adminGet } from "@/lib/auth/admin-data";
import type { MentorshipRow, SessionRow } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Group sessions" };

/** Mentor workspace, group sessions with several mentees (U5; content from M7.5b). */
export default function MentorSessionsPage() {
  return (
    <MentorPage path="/app/mentor/sessions" title="Group sessions" intro="Plan online sessions with several of your mentees at once.">
      <SessionsLoader />
    </MentorPage>
  );
}

async function SessionsLoader() {
  const [mentees, groups, zone] = await Promise.all([
    adminGet<{ data: MentorshipRow[] }>("/mentorship/mentorships?as=mentor"),
    adminGet<{ data: SessionRow[] }>("/mentorship/group-sessions"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);
  if (mentees.status !== "ok") return <MentorLoadError what="Your group sessions" />;
  return (
    <GroupSessions
      timeZone={zone.status === "ok" ? zone.data.data.time_zone : DEFAULT_ZONE}
      mentees={mentees.data.data.filter((m) => m.role === "mentor" && m.status === "active")}
      initial={groups.status === "ok" ? groups.data.data : []}
    />
  );
}
