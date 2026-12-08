"use client";

import { BellIcon } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";

import { api, ApiError } from "@/lib/api-client";
import { goTo } from "@/lib/navigation";
import type { NotificationWorkspace, SessionUser, UnreadCounts } from "@/lib/auth/types";

/** Refreshed every minute while the page is open and visible (M3.10.4, D-134 T7). */
export const UNREAD_REFRESH_MS = 60_000;

/** The notifications workspace for the current page: the one in the path, else the first the person has. */
export function noticeWorkspace(pathname: string, workspaces: SessionUser["workspaces"]): NotificationWorkspace | null {
  const own = workspaces.map((w) => w.slug).filter((s): s is NotificationWorkspace => s === "talent" || s === "employer");
  const inPath = own.find((s) => pathname.startsWith(`/app/${s}`));
  return inPath ?? own[0] ?? null;
}

export function unreadLabel(count: number): string {
  return count === 0 ? "Notifications, none unread" : count === 1 ? "Notifications, 1 unread" : `Notifications, ${count} unread`;
}

/**
 * The Notifications link in the header (M3.10.4): opens the list for the current workspace and shows
 * how many notices are unread there, refreshed when the page changes and every minute.
 */
export function NotificationBell({ workspaces }: { workspaces: SessionUser["workspaces"] }) {
  const pathname = usePathname() ?? "";
  const workspace = noticeWorkspace(pathname, workspaces);
  const [counts, setCounts] = useState<UnreadCounts | null>(null);

  useEffect(() => {
    if (!workspace) return;
    let alive = true;
    const load = () => {
      if (document.visibilityState !== "visible") return;
      api
        .get<{ data: UnreadCounts }>("/me/notifications/unread")
        .then((res) => alive && setCounts(res.data))
        .catch((error: unknown) => {
          // The first request after a suspension is the only one told why (the API then ends the
          // session), so say it here rather than letting the next page show a plain sign-in.
          if (alive && error instanceof ApiError && error.code === "account_suspended") goTo("/login?reason=suspended");
        });
    };
    load();
    const timer = window.setInterval(load, UNREAD_REFRESH_MS);
    document.addEventListener("visibilitychange", load);
    return () => {
      alive = false;
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", load);
    };
  }, [workspace, pathname]);

  if (!workspace) return null;
  const count = counts?.[workspace] ?? 0;

  return (
    <Link
      href={`/app/${workspace}/notifications`}
      aria-label={unreadLabel(count)}
      className="relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-white/80 hover:bg-white/10 hover:text-white"
    >
      <BellIcon aria-hidden="true" className="size-5" />
      {count > 0 && (
        <span aria-hidden="true" className="absolute top-1.5 right-1 min-w-5 rounded-full bg-white px-1 text-center text-xs font-semibold text-brand-navy">
          {count > 99 ? "99+" : count}
        </span>
      )}
    </Link>
  );
}
