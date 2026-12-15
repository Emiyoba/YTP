import type { Metadata } from "next";
import { Suspense } from "react";

import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { TrainerProvider } from "@/components/learning/trainer-provider";
import { adminGet } from "@/lib/auth/admin-data";
import type { LearningProvider } from "@/lib/learning";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.partner;

export const metadata: Metadata = { title: content.title };

/** Training Partner workspace. M8.2 (§11.2): the trainer's own provider record replaces the "Partner profile" placeholder. */
export default function PartnerWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="partner" path="/app/partner">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <div className="mx-auto w-full max-w-3xl px-4 pt-8 sm:px-6">
              <Provider />
            </div>
            <PlannedFeatures items={content.planned} />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Provider() {
  const result = await adminGet<{ data: LearningProvider | null }>("/learning/provider");
  if (result.status !== "ok") return <FormMessage tone="error">Your provider record could not be loaded. Try again shortly.</FormMessage>;
  return <TrainerProvider initial={result.data.data} />;
}
