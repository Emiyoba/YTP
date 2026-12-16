import Link from "next/link";

import { daysSince, longDate, STATUS_LABEL, type ReviewQueueRow } from "@/lib/courses";

/** The review queue (M8.4 §4.4): waiting first, oldest first, then decisions of the last 30 days. Server-rendered. */
export function ReviewQueue({ rows }: { rows: ReviewQueueRow[] }) {
  const waiting = rows.filter((r) => r.status === "submitted" || r.status === "in_review");
  const decided = rows.filter((r) => r.status !== "submitted" && r.status !== "in_review");
  return (
    <div className="space-y-8">
      <section aria-labelledby="queue-waiting" className="space-y-3">
        <h2 id="queue-waiting" className="text-lg font-semibold">
          With YTP ({waiting.length})
        </h2>
        {waiting.length === 0 ? (
          <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No course is waiting for review.</p>
        ) : (
          <ul aria-label="Courses with YTP" className="divide-y rounded-xl border bg-card">
            {waiting.map((r) => (
              <QueueRow key={r.id} row={r} />
            ))}
          </ul>
        )}
      </section>
      <section aria-labelledby="queue-decided" className="space-y-3">
        <h2 id="queue-decided" className="text-lg font-semibold">
          Decided in the last 30 days
        </h2>
        {decided.length === 0 ? (
          <p className="text-sm text-muted-foreground">None.</p>
        ) : (
          <ul aria-label="Recent decisions" className="divide-y rounded-xl border bg-card">
            {decided.map((r) => (
              <QueueRow key={r.id} row={r} />
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function QueueRow({ row }: { row: ReviewQueueRow }) {
  const days = daysSince(row.submitted_at);
  const who = row.status === "in_review" ? (row.mine ? "You have it" : `With ${row.reviewer ?? "a reviewer"}`) : null;
  return (
    <li className="space-y-1 p-4 text-sm">
      <Link href={`/app/admin/learning/reviews/${row.id}`} className="inline-flex min-h-11 items-center font-medium break-words text-primary underline-offset-2 hover:underline">
        {row.title}
      </Link>
      <p className="text-muted-foreground">
        {row.provider.public_name} · version {row.version_no} ({row.is_new ? "new course" : "changes to a published course"}) · {STATUS_LABEL[row.status] ?? row.status}
        {row.status === "submitted" || row.status === "in_review" ? ` · waiting ${days} ${days === 1 ? "day" : "days"}` : row.decided_at ? ` · ${longDate(row.decided_at)}` : ""}
        {who && ` · ${who}`}
      </p>
      {row.paused && <p className="font-medium text-amber-900">Paused: the provider is suspended.</p>}
      {row.conflict && <p className="text-muted-foreground">You can&apos;t review this one: {row.conflict.charAt(0).toLowerCase() + row.conflict.slice(1)}</p>}
    </li>
  );
}
