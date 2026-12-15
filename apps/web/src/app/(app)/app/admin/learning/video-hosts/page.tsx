import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { AdminVideoHosts } from "@/components/learning/admin-video-hosts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { VideoHost } from "@/lib/courses";

export const metadata: Metadata = { title: "Video hosts" };

/** The video host allow-list (M8.3, C5): staff holding `learning.providers.manage`. */
export default function VideoHostsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/video-hosts">
        {(user) => (hasPermission(user, "learning.providers.manage") ? <Hosts /> : <AccessDenied what="video hosts" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Hosts() {
  const result = await adminGet<{ data: VideoHost[] }>("/admin/learning/video-hosts");
  if (result.status === "forbidden") return <AccessDenied what="video hosts" />;
  return (
    <>
      <WorkspaceHeading
        title="Video hosts"
        intro="Course videos can only link to these sites. Learners open the video on the site itself; YTP doesn't play it. Switching a site off stops new video links; links already added stay."
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <AdminVideoHosts initial={result.data.data} /> : <FormMessage tone="error">The list could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
