import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MonitoringSettingsForm } from "@/components/mentorship/mentorship-monitoring";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { MonitoringSettings } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship settings" };

/** Monitoring thresholds (M7.9b, T15, D-202): `mentorship.settings.manage`. Each change is audited. */
export default function MentorshipSettingsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/settings">
        {(user) => (hasPermission(user, "mentorship.settings.manage") ? <Settings /> : <AccessDenied what="mentorship settings" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Settings() {
  const result = await adminGet<{ data: MonitoringSettings }>("/admin/mentorship/settings");
  if (result.status === "forbidden") return <AccessDenied what="mentorship settings" />;
  return (
    <>
      <WorkspaceHeading title="Mentorship settings" intro="When quiet mentorships are nudged and flagged, and how often mentees are asked how their mentorship is going." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <MonitoringSettingsForm initial={result.data.data} /> : <FormMessage tone="error">The settings could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
