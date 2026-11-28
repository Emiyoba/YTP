import Link from "next/link";

import type { Completeness } from "@/lib/auth/types";

/**
 * Profile completion (D-046): how much of the currently available sections
 * is filled in. Never a rating of the person or their employability.
 */
export function ProfileCompletion({
  completeness,
  maxSteps = 3,
  showAll = false,
}: {
  completeness: Completeness;
  maxSteps?: number;
  showAll?: boolean;
}) {
  const missing = completeness.items.filter((i) => !i.done);
  const steps = showAll ? completeness.items : missing.slice(0, maxSteps);

  return (
    <section aria-labelledby="completion-heading" className="rounded-xl border bg-card p-5">
      <div className="flex items-baseline justify-between gap-3">
        <h2 id="completion-heading" className="font-semibold text-brand-navy">
          Profile completion
        </h2>
        <span className="text-sm font-medium" aria-hidden="true">
          {completeness.percent}%
        </span>
      </div>
      <div
        role="progressbar"
        aria-labelledby="completion-heading"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={completeness.percent}
        aria-valuetext={`${completeness.percent}% of the currently available profile sections filled in (${completeness.completed} of ${completeness.total} items)`}
        className="mt-3 h-2 overflow-hidden rounded-full bg-secondary"
      >
        <div className="h-full rounded-full bg-primary" style={{ width: `${completeness.percent}%` }} />
      </div>
      <p className="mt-3 text-sm text-muted-foreground">{completeness.note}</p>

      {steps.length > 0 ? (
        <>
          <h3 className="mt-4 text-sm font-medium">{showAll ? "Checklist" : "Suggested next steps"}</h3>
          <ul className="mt-2 space-y-1.5 text-sm">
            {steps.map((item) => (
              <li key={item.key} className="flex items-start gap-2">
                <span aria-hidden="true" className={item.done ? "text-emerald-700" : "text-muted-foreground"}>
                  {item.done ? "✓" : "○"}
                </span>
                {item.done ? (
                  <span>
                    {item.label} <span className="sr-only">(done)</span>
                  </span>
                ) : (
                  <Link href={item.href} className="text-primary hover:underline">
                    {item.label}
                  </Link>
                )}
              </li>
            ))}
          </ul>
        </>
      ) : (
        <p className="mt-4 text-sm">All currently available sections are filled in.</p>
      )}
    </section>
  );
}
