"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { noticesChanged } from "@/components/app/notification-bell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { NotificationEntry, NotificationsResponse, NotificationWorkspace } from "@/lib/auth/types";
import { safeNotificationLink } from "@/lib/notification-links";

const when = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" });

/**
 * The signed-in person's notifications for one workspace (M3.8, D-102 item D6, D-113): newest
 * first, 20 to a page. Opening a notice, or "Mark as read", marks it read; only the person sees it.
 */
export function NotificationList({
  workspace,
  initial,
  basePath,
}: {
  workspace: NotificationWorkspace;
  initial: NotificationsResponse;
  basePath: string;
}) {
  const router = useRouter();
  const [items, setItems] = useState<NotificationEntry[]>(initial.data);
  const [unread, setUnread] = useState(initial.unread);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const { current_page: page, last_page: last, total } = initial.meta;

  function markLocally(id: string) {
    if (!items.some((n) => n.id === id && !n.read)) return;
    setItems((list) => list.map((n) => (n.id === id ? { ...n, read: true } : n)));
    setUnread((count) => Math.max(0, count - 1));
  }

  async function markRead(id: string) {
    setMessage(null);
    try {
      await api.post(`/me/notifications/${id}/read`);
      markLocally(id);
      noticesChanged();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    }
  }

  async function markAll() {
    setBusy(true);
    setMessage(null);
    try {
      await api.post("/me/notifications/read-all", { workspace });
      setItems((list) => list.map((n) => ({ ...n, read: true })));
      setUnread(0);
      noticesChanged();
      setMessage({ tone: "success", text: "All notifications are marked as read." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="notifications-heading" className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="notifications-heading" className="text-lg font-semibold text-brand-navy">
          Your notifications
        </h2>
        <p className="text-sm text-muted-foreground" role="status">
          {unread === 0 ? "No unread notifications" : unread === 1 ? "1 unread notification" : `${unread} unread notifications`}
        </p>
        {unread > 0 && (
          <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={markAll}>
            Mark all as read
          </Button>
        )}
      </div>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      {items.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No notifications yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Updates about your activity on YTP will appear here, and are also sent by email.</p>
        </div>
      ) : (
        <ul className="divide-y rounded-xl border bg-card" aria-label="Notifications">
          {items.map((n) => {
            const link = safeNotificationLink(n.link);
            return (
              <li key={n.id} className="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-1">
                  <p className="flex flex-wrap items-center gap-2">
                    {!n.read && <Badge>New</Badge>}
                    {link ? (
                      <Link
                        href={link}
                        onClick={() => void (n.read ? null : api.post(`/me/notifications/${n.id}/read`).then(noticesChanged).catch(() => null))}
                        className="font-medium break-words text-primary underline-offset-2 hover:underline"
                      >
                        {n.title}
                      </Link>
                    ) : (
                      <span className="font-medium break-words">{n.title}</span>
                    )}
                  </p>
                  <p className="text-sm break-words">{n.body}</p>
                  <p className="text-xs text-muted-foreground">{when.format(new Date(n.created_at))}</p>
                </div>
                {!n.read && (
                  <Button type="button" variant="ghost" className="min-h-11 shrink-0 self-start" aria-label={`Mark as read: ${n.title}`} onClick={() => markRead(n.id)}>
                    Mark as read
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {last > 1 && (
        <nav aria-label="Notification pages" className="flex flex-wrap items-center justify-between gap-3 text-sm">
          {page > 1 ? (
            <Link href={`${basePath}?page=${page - 1}`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
              Newer
            </Link>
          ) : (
            <span />
          )}
          <span className="text-muted-foreground">
            Page {page} of {last} ({total} in all)
          </span>
          {page < last ? (
            <Link href={`${basePath}?page=${page + 1}`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
              Older
            </Link>
          ) : (
            <span />
          )}
        </nav>
      )}
    </section>
  );
}

/** Overview panel: the unread count and the latest few notices, with a link to the full list. */
export function NotificationsPanel({ data, href }: { data: NotificationsResponse; href: string }) {
  const latest = data.data.slice(0, 3);
  return (
    <section aria-labelledby="notifications-panel-heading" className="rounded-xl border bg-card p-5 md:col-span-2">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="notifications-panel-heading" className="font-semibold text-brand-navy">
          Notifications
        </h2>
        <Link href={href} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
          {data.unread > 0 ? `See all (${data.unread} unread)` : "See all notifications"}
        </Link>
      </div>
      {latest.length === 0 ? (
        <p className="mt-2 text-sm text-muted-foreground">No notifications yet. Updates about your activity will appear here.</p>
      ) : (
        <ul className="mt-3 space-y-2 text-sm" aria-label="Latest notifications">
          {latest.map((n) => (
            <li key={n.id} className="flex flex-wrap items-center gap-2">
              {!n.read && <Badge>New</Badge>}
              <span className="break-words">{n.title}</span>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
