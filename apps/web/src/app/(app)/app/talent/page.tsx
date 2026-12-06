import type { Metadata } from "next";
import { Suspense } from "react";

import { ComingSoonPanel } from "@/components/app/coming-soon";
import { NotificationsOverview } from "@/components/app/notifications-page";
import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { ProfileCompletion } from "@/components/talent/profile-completion";
import { ReviewIndicator } from "@/components/talent/review-indicator";
import { getModerationSummary, getTalentProfile } from "@/lib/talent-data";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.talent;

export const metadata: Metadata = { title: content.title };

/** Talent workspace Overview (D-031). Panels without real data are "Coming soon". */
export default function TalentOverviewPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="talent" path="/app/talent">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <div className="mx-auto grid w-full max-w-5xl gap-4 px-4 py-8 sm:px-6 md:grid-cols-2">
              <Suspense fallback={null}>
                <OverviewReviews />
              </Suspense>
              <Suspense fallback={<p className="text-sm text-muted-foreground">Loading profile completion…</p>}>
                <OverviewCompletion />
              </Suspense>
              <ComingSoonPanel title="Latest jobs and internships">
                Opportunities reviewed by the YTP team will be listed here.
              </ComingSoonPanel>
              <Suspense fallback={null}>
                <NotificationsOverview workspace="talent" />
              </Suspense>
              <ComingSoonPanel title="Career and learning recommendations">
                Suggestions for courses and next steps will appear here.
              </ComingSoonPanel>
              <ComingSoonPanel title="Announcements and programmes">
                News and programmes from YTP will appear here.
              </ComingSoonPanel>
            </div>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

/** Unread review updates (D-082 item 3): shown only when at least one is unread; nothing if the count cannot be read. */
async function OverviewReviews() {
  const summary = await getModerationSummary();
  return summary.status === "ok" ? <ReviewIndicator unseen={summary.data.data.unseen} /> : null;
}

/** Live completion panel (D-046): currently available sections only, not a rating. */
async function OverviewCompletion() {
  const result = await getTalentProfile();
  if (result.status !== "ok") {
    return <ComingSoonPanel title="Profile completion">Your profile completion could not be loaded right now.</ComingSoonPanel>;
  }
  return <ProfileCompletion completeness={result.data.completeness} />;
}
