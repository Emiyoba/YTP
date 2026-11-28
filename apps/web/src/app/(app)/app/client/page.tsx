import type { Metadata } from "next";
import { Suspense } from "react";

import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.client;

export const metadata: Metadata = { title: content.title };

export default function ClientWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="client" path="/app/client">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <PlannedFeatures items={content.planned} />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}
