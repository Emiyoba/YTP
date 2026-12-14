import { Suspense, type ReactNode } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";

/**
 * One page of the Mentor workspace (U5, D-215): access is checked server-side, then the page heading and
 * its own section. Each page loads only the data it shows.
 */
export function MentorPage({ path, title, intro, bare = false, children }: { path: string; title: string; intro: ReactNode; bare?: boolean; children: ReactNode }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="mentor" path={path}>
        {() => (
          <>
            <WorkspaceHeading title={title} intro={intro} />
            <Suspense fallback={<WorkspaceLoading />}>
              {bare ? children : <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">{children}</div>}
            </Suspense>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

export function MentorLoadError({ what }: { what: string }) {
  return <FormMessage tone="error">{what} could not be loaded. Please reload the page.</FormMessage>;
}

export const DEFAULT_ZONE = "Africa/Lusaka";
