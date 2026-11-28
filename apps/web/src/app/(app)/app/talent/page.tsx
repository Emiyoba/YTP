import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { ComingSoonPanel } from "@/components/app/coming-soon";
import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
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
              <ComingSoonPanel title="Profile completion">
                Your progress will appear here once{" "}
                <Link href="/app/talent/profile" className="text-primary hover:underline">
                  My Talent Profile
                </Link>{" "}
                opens. It will show how much of your profile is filled in, not a rating of you.
              </ComingSoonPanel>
              <ComingSoonPanel title="Latest jobs and internships">
                Opportunities reviewed by IAZ will be listed here.
              </ComingSoonPanel>
              <ComingSoonPanel title="Application activity">
                Updates on the opportunities you apply for will appear here.
              </ComingSoonPanel>
              <ComingSoonPanel title="Career and learning recommendations">
                Suggestions for courses and next steps will appear here.
              </ComingSoonPanel>
              <ComingSoonPanel title="Announcements and programmes">
                News and programmes from IAZ will appear here.
              </ComingSoonPanel>
            </div>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}
