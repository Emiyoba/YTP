import { Suspense } from "react";

import { AccountMenu } from "@/components/app/account-menu";
import { NotificationBell } from "@/components/app/notification-bell";
import { WorkspaceSwitcher } from "@/components/app/workspace-switcher";
import { Logo } from "@/components/site/logo";
import { requireUser } from "@/lib/auth/session";

/** Header for signed-in pages (U2: the switcher and the account details are menus). The user-specific part streams in. */
export function AppHeader() {
  return (
    <header className="sticky top-0 z-40 border-b border-white/10 bg-brand-navy text-white shadow-sm">
      <a
        href="#main"
        className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-3 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-brand-navy"
      >
        Skip to content
      </a>
      <div className="flex h-16 w-full items-center justify-between gap-3 px-4 sm:px-6">
        <Logo href="/app" compact />
        <Suspense fallback={<span className="text-sm text-white/60">Loading…</span>}>
          <UserNav />
        </Suspense>
      </div>
    </header>
  );
}

async function UserNav() {
  const user = await requireUser();

  return (
    <nav aria-label="Account" className="flex items-center gap-1 sm:gap-2">
      <WorkspaceSwitcher workspaces={user.workspaces} />
      <NotificationBell workspaces={user.workspaces} />
      <AccountMenu user={user} />
    </nav>
  );
}
