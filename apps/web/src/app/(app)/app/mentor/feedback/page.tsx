import type { Metadata } from "next";

import { MentorPage } from "@/components/mentorship/mentor-page";
import { FeedbackSummaryCard, MonitoringTransparency } from "@/components/mentorship/mentorship-monitoring";
import { adminGet } from "@/lib/auth/admin-data";
import type { FeedbackSummary } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Feedback" };

/** Mentor workspace, mentees' feedback averages and what YTP monitors (U5; content from M7.9b). */
export default function MentorFeedbackPage() {
  return (
    <MentorPage path="/app/mentor/feedback" title="Feedback" intro="What your mentees said overall, once enough have answered, and what YTP watches.">
      <FeedbackLoader />
    </MentorPage>
  );
}

async function FeedbackLoader() {
  const summary = await adminGet<{ data: FeedbackSummary }>("/mentorship/feedback-summary");
  return (
    <>
      {summary.status === "ok" && <FeedbackSummaryCard summary={summary.data.data} />}
      <MonitoringTransparency role="mentor" />
    </>
  );
}
