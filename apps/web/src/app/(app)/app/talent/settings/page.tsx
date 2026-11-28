import type { Metadata } from "next";
import { Suspense } from "react";

import { AccountSettings } from "@/components/app/account-settings";
import { WorkspaceLoading } from "@/components/app/workspace-shell";

export const metadata: Metadata = { title: "Account settings" };

/**
 * Account settings inside the Talent workspace layout, so the sidebar stays in
 * place (D-031). Same components and API as /app/account, which still works.
 */
export default function TalentSettingsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <AccountSettings next="/app/talent/settings" />
    </Suspense>
  );
}
