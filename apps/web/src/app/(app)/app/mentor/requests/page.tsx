import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorRequests } from "@/components/mentorship/mentor-requests";
import { adminGet } from "@/lib/auth/admin-data";
import type { MentorRequest, MentorshipRow } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Requests and mentees" };

/** Mentor workspace, requests and mentees (U5; content from M7.4). */
export default function MentorRequestsPage() {
  return (
    <MentorPage path="/app/mentor/requests" title="Requests and mentees" intro="Answer mentorship requests and open the mentorships you are in.">
      <RequestsLoader />
    </MentorPage>
  );
}

async function RequestsLoader() {
  const [received, mentees] = await Promise.all([
    adminGet<{ data: MentorRequest[] }>("/mentorship/requests/received"),
    adminGet<{ data: MentorshipRow[]; capacity: { used: number; max: number } }>("/mentorship/mentorships?as=mentor"),
  ]);
  if (received.status !== "ok" || mentees.status !== "ok") return <MentorLoadError what="Your requests and mentees" />;
  return <MentorRequests initial={received.data.data} mentorships={mentees.data.data} capacity={mentees.data.capacity} />;
}
