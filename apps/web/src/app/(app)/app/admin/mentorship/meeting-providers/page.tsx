import type { Metadata } from "next";
import { Suspense } from "react";

import {
  AccessDenied,
  WorkspaceGate,
  WorkspaceHeading,
  WorkspaceLoading,
} from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import {
  MeetingProvidersAdmin,
  type MeetingProviderRow,
} from "@/components/mentorship/meeting-providers-admin";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";

export const metadata: Metadata = { title: "Meeting services" };

/** The meeting-service allow-list for mentorship sessions (H9, L2, D-161): staff holding `mentorship.settings.manage`. */
export default function MeetingProvidersPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate
        workspace="admin"
        path="/app/admin/mentorship/meeting-providers"
      >
        {(user) =>
          hasPermission(user, "mentorship.settings.manage") ? (
            <Providers />
          ) : (
            <AccessDenied what="meeting services" />
          )
        }
      </WorkspaceGate>
    </Suspense>
  );
}

async function Providers() {
  const result = await adminGet<{ data: MeetingProviderRow[] }>(
    "/admin/mentorship/meeting-providers",
  );
  if (result.status === "forbidden")
    return <AccessDenied what="meeting services" />;
  return (
    <>
      <WorkspaceHeading
        title="Meeting services"
        intro="Mentors can add a session link only from these online meeting services. Switching one off stops new links; links already added stay."
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? (
          <MeetingProvidersAdmin initial={result.data.data} />
        ) : (
          <FormMessage tone="error">
            The list could not be loaded. Try again shortly.
          </FormMessage>
        )}
      </div>
    </>
  );
}
