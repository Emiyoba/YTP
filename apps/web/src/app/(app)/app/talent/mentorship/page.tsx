import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { MenteeMentorshipContent } from "@/components/mentorship/mentee-mentorship-content";

export const metadata: Metadata = { title: "Mentorship" };

/** Talent workspace section: the same mentorship page as /app/mentorship (M7.4, D-156). Access is checked by the talent layout. */
export default function TalentMentorshipPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <MenteeMentorshipContent next="/app/talent/mentorship" />
    </Suspense>
  );
}
