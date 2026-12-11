import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { MenteeMentorshipContent } from "@/components/mentorship/mentee-mentorship-content";

export const metadata: Metadata = { title: "Mentorship" };

/** Mentorship for every signed-in account (M7.4 §4.5, D-156): find a mentor, requests, mentorships, blocks. */
export default function MentorshipPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <MenteeMentorshipContent next="/app/mentorship" />
    </Suspense>
  );
}
