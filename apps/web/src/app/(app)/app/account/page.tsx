import type { Metadata } from "next";
import { Suspense } from "react";

import { AccountSettings } from "@/components/app/account-settings";
import { WorkspaceLoading } from "@/components/app/workspace-shell";

export const metadata: Metadata = { title: "Account settings" };

/** Account settings for every signed-in user (also shown at /app/talent/settings). */
export default function AccountPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <AccountSettings next="/app/account" />
    </Suspense>
  );
}
