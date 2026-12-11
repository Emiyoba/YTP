import Link from "next/link";
import { Suspense } from "react";

import { NotificationBell } from "@/components/app/notification-bell";
import { WorkspaceSwitcher } from "@/components/app/workspace-switcher";
import { LogoutButton } from "@/components/auth/verification";
import { Logo } from "@/components/site/logo";
import { requireUser } from "@/lib/auth/session";

/** Header for signed-in pages. The user-specific part streams in. */
export function AppHeader() {
  return (
    <header className="sticky top-0 z-40 border-b border-white/10 bg-brand-navy text-white">
      <a
        href="#main"
        className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-3 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-brand-navy"
      >
        Skip to content
      </a>
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 px-4 sm:px-6">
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
    <nav aria-label="Account" className="flex items-center gap-2 sm:gap-4">
      <WorkspaceSwitcher workspaces={user.workspaces} />
      <NotificationBell workspaces={user.workspaces} />
      <Link href="/app/mentorship" className="hidden min-h-11 items-center text-sm sm:inline-flex text-white/80 hover:text-white">
        Mentorship
      </Link>
      <Link href="/app/account" className="hidden text-sm text-white/80 hover:text-white md:inline">
        {user.full_name}
      </Link>
      <Link href="/app/account" className="text-sm text-white/80 hover:text-white md:hidden">
        Account
      </Link>
      <LogoutButton className="text-white hover:bg-white/10 hover:text-white" />
    </nav>
  );
}
