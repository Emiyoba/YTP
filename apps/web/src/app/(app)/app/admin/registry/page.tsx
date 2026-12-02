import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { RegistryWorkspace } from "@/components/registry/registry-workspace";
import { hasPermission } from "@/lib/auth/routing";

export const metadata: Metadata = { title: "Talent registry" };

/** The talent registry for Registry and Verification Officers (M2 Stage 8, D-098). */
export default function RegistryPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/registry">
        {(user) =>
          hasPermission(user, "talent.registry.view") ? (
            <>
              <WorkspaceHeading
                title="Talent registry"
                intro={
                  <>
                    Every access is recorded with your reason and shown to the young person by role.{" "}
                    <Link href="/app/admin" className="text-primary underline underline-offset-2">
                      Back to administration
                    </Link>
                  </>
                }
              />
              <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
                <RegistryWorkspace canOpenDocuments={hasPermission(user, "talent.registry.documents.view")} />
              </div>
            </>
          ) : (
            <AccessDenied what="the talent registry" />
          )
        }
      </WorkspaceGate>
    </Suspense>
  );
}
