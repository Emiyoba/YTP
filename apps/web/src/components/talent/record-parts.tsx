"use client";

import { useState, type ReactNode } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import type { Verification } from "@/lib/auth/types";

/**
 * Verification badge (D-051). In M2 every record is self-declared: entering
 * information never makes it verified.
 */
export function VerificationBadge({
  verification,
  title = "Added by you. Not verified by IAZ.",
}: {
  verification: Verification;
  title?: string;
}) {
  return (
    <Badge variant="outline" title={title}>
      {verification.label}
    </Badge>
  );
}

export const selfDeclaredNote =
  "Information you add is shown as self-declared. Verification by IAZ will be introduced in a later release.";

/**
 * A user-supplied external link (D-084): opened in a new tab with
 * rel="noopener noreferrer nofollow". Anything other than an https:// address
 * is shown as plain text and never made clickable (defence in depth; the API
 * accepts https only).
 */
export function ExternalLink({ href, children, label }: { href: string; children: ReactNode; label?: string }) {
  if (!/^https:\/\/[^\s]+$/i.test(href)) return <span className="text-sm break-all">{children}</span>;
  // An explicit name: name computation can drop the space before visually hidden text.
  const name = label ?? (typeof children === "string" ? children : undefined);
  return (
    <a
      href={href}
      target="_blank"
      rel="noopener noreferrer nofollow"
      aria-label={name ? `${name} (opens in a new tab)` : undefined}
      className="text-sm break-all text-primary underline underline-offset-2"
    >
      {children}
      {!name && <span className="sr-only"> (opens in a new tab)</span>}
    </a>
  );
}

/** The host name of a URL for display, or the URL itself if it cannot be parsed. */
export function displayHost(url: string): string {
  try {
    return new URL(url).host;
  } catch {
    return url;
  }
}

/** Neutral wording for screens added from Stage 5 (D-083, D-084). */
export const selfDeclaredText = {
  note: "Information you add is shown as self-declared: it is your own account and has not been checked.",
  badgeTitle: "Added by you. Not checked.",
} as const;

const monthFormatter = new Intl.DateTimeFormat("en-GB", { month: "short", year: "numeric", timeZone: "UTC" });

/** "2023-01" → "Jan 2023". */
export function formatMonth(value: string | null): string | null {
  if (!value) return null;
  const [year, month] = value.split("-").map(Number);
  return monthFormatter.format(new Date(Date.UTC(year, month - 1, 1)));
}

/** Edit, move up/down (keyboard-accessible ordering) and confirmed delete. */
export function RecordActions({
  label,
  index,
  count,
  busy,
  onEdit,
  onMove,
  onDelete,
}: {
  label: string;
  index: number;
  count: number;
  busy: boolean;
  onEdit: () => void;
  onMove: (direction: -1 | 1) => void;
  onDelete: () => void;
}) {
  const [confirming, setConfirming] = useState(false);

  if (confirming) {
    return (
      <div role="group" aria-label={`Confirm deleting ${label}`} className="flex flex-wrap items-center gap-2">
        <span className="text-sm">Delete this record? This cannot be undone.</span>
        <Button type="button" size="sm" variant="destructive" disabled={busy} onClick={onDelete}>
          Delete
        </Button>
        <Button type="button" size="sm" variant="outline" onClick={() => setConfirming(false)}>
          Cancel
        </Button>
      </div>
    );
  }

  return (
    <div className="flex flex-wrap gap-2">
      <Button type="button" size="sm" variant="outline" onClick={onEdit} aria-label={`Edit ${label}`}>
        Edit
      </Button>
      <Button type="button" size="sm" variant="outline" disabled={busy || index === 0} onClick={() => onMove(-1)} aria-label={`Move up: ${label}`}>
        Move up
      </Button>
      <Button type="button" size="sm" variant="outline" disabled={busy || index === count - 1} onClick={() => onMove(1)} aria-label={`Move down: ${label}`}>
        Move down
      </Button>
      <Button type="button" size="sm" variant="ghost" onClick={() => setConfirming(true)} aria-label={`Delete ${label}`}>
        Delete
      </Button>
    </div>
  );
}

/** New order after moving item `index` by `direction`. */
export function moved<T extends { id: string }>(items: T[], index: number, direction: -1 | 1): string[] {
  const ids = items.map((i) => i.id);
  const target = index + direction;
  if (target < 0 || target >= ids.length) return ids;
  [ids[index], ids[target]] = [ids[target], ids[index]];
  return ids;
}
