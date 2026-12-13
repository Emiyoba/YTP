import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MonitoringScreen } from "@/components/mentorship/mentorship-monitoring";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { MonitoringOverview } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship monitoring" };

/** Mentorship monitoring (M7.9b, M7_9_PLAN T12 to T14, D-202): `mentorship.monitor`. Counts and states only. */
export default function MonitoringPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/monitoring">
        {(user) => (hasPermission(user, "mentorship.monitor") ? <Overview /> : <AccessDenied what="mentorship monitoring" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Overview() {
  const result = await adminGet<{ data: MonitoringOverview }>("/admin/mentorship/monitoring");
  if (result.status === "forbidden") return <AccessDenied what="mentorship monitoring" />;
  return (
    <>
      <WorkspaceHeading title="Mentorship monitoring" intro="How mentorships are going, from counts, dates and check-in answers. Opening one mentorship's detail is recorded." />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <MonitoringScreen initial={result.data.data} /> : <FormMessage tone="error">Monitoring could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
