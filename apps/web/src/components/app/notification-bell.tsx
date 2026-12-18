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

/** Window event sent once a notice is marked read, so the bell recounts at once rather than at the next minute. */
export const NOTICES_CHANGED = "ytp:notices-changed";

/** Tells the bell that notices were marked read. Send it after the request has finished. */
export function noticesChanged(): void {
  window.dispatchEvent(new Event(NOTICES_CHANGED));
}

/** The notifications workspace for the current page: the one in the path, else the first the person has. */
export function noticeWorkspace(pathname: string, workspaces: SessionUser["workspaces"]): NotificationWorkspace | null {
  // M7.8a (D-189): mentorship pages (the Mentor workspace and the mentee pages) show the mentorship list, open to everyone signed in.
  if (/^\/app\/(mentor|mentorship|talent\/mentorship)(\/|$)/.test(pathname)) return "mentorship";
  // M8.10 (N1, D-262): the Learning Centre and the Partner workspace show the learning list.
  if (/^\/app\/(learning|partner)(\/|$)/.test(pathname)) return "learning";
  const own = workspaces.map((w) => w.slug).filter((s): s is "talent" | "employer" => s === "talent" || s === "employer");
  const inPath = own.find((s) => pathname.startsWith(`/app/${s}`));
  return inPath ?? own[0] ?? null;
}

export function unreadLabel(count: number): string {
  return count === 0 ? "Notifications, none unread" : count === 1 ? "Notifications, 1 unread" : `Notifications, ${count} unread`;
}

/**
 * The Notifications link in the header (M3.10.4): opens the list for the current workspace and shows
 * how many notices are unread there, refreshed when the page changes, when a notice is marked read and every minute.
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
    window.addEventListener(NOTICES_CHANGED, load);
    return () => {
      alive = false;
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", load);
      window.removeEventListener(NOTICES_CHANGED, load);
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
