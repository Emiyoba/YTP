import { redirect } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { homeFor } from "@/lib/auth/routing";
import { requireUser } from "@/lib/auth/session";

/** /app sends each user to their remembered (or first authorised) workspace. */
export default function AppHome() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <RouteToWorkspace />
    </Suspense>
  );
}

async function RouteToWorkspace() {
  const user = await requireUser({ next: "/app" });
  redirect(homeFor(user));
  return null;
}
