import Link from "next/link";

/**
 * Overview indicator for unread review updates (checkpoint 4.3 P6c, D-082
 * item 3). Shown only when at least one update is unread; it carries the count
 * only, never any moderation detail.
 */
export function ReviewIndicator({ unseen }: { unseen: number }) {
  if (!Number.isInteger(unseen) || unseen < 1) return null;
  const updates = unseen === 1 ? "1 new review update" : `${unseen} new review updates`;

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-primary/30 bg-secondary p-4 md:col-span-2">
      <p className="text-sm">
        You have <span className="font-semibold">{updates}</span>.
      </p>
      <Link
        href="/app/talent/profile/reviews"
        className="inline-flex min-h-11 items-center rounded-md border bg-background px-3 text-sm font-medium hover:bg-secondary"
      >
        View your reviews
      </Link>
    </div>
  );
}
