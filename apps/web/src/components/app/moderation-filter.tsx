import Link from "next/link";

import { query } from "@/lib/auth/admin-data";

/** Status filter links for the moderator screens (P7). Server-compatible. */
export function StatusFilter({
  base,
  label,
  options,
  current,
  extra = {},
}: {
  base: string;
  label: string;
  options: readonly { value: string; label: string }[];
  current: string;
  extra?: Record<string, string | undefined>;
}) {
  return (
    <nav aria-label={label} className="flex flex-wrap gap-2 text-sm">
      {options.map((o) => (
        <Link
          key={o.value}
          href={`${base}${query({ ...extra, status: o.value })}`}
          aria-current={o.value === current ? "page" : undefined}
          className="inline-flex min-h-11 items-center rounded-full border px-3 aria-[current=page]:border-primary aria-[current=page]:text-primary"
        >
          {o.label}
        </Link>
      ))}
    </nav>
  );
}

/** "Page N of M" links; nothing when there is one page. */
export function Pager({ base, page, last, extra = {} }: { base: string; page: number; last: number; extra?: Record<string, string | undefined> }) {
  if (last <= 1) return null;
  return (
    <nav aria-label="Pages" className="flex items-center gap-3 text-sm">
      {page > 1 && <Link href={`${base}${query({ ...extra, page: String(page - 1) })}`} className="underline">Previous</Link>}
      <span>
        Page {page} of {last}
      </span>
      {page < last && <Link href={`${base}${query({ ...extra, page: String(page + 1) })}`} className="underline">Next</Link>}
    </nav>
  );
}

/** A whole page number from the query string, defaulting to 1. */
export function pageParam(value: string | undefined): number {
  const n = Number(value);
  return Number.isInteger(n) && n > 0 ? n : 1;
}
