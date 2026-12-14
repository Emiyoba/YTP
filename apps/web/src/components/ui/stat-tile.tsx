import Link from "next/link"
import type { ReactNode } from "react"

import { cn } from "@/lib/utils"

/**
 * A count with a label, linking to where it can be acted on (UI kit, U3, D-211). Only real numbers from the
 * API go in `value` (Y6). `attention` adds a gold marker when something waits for the person.
 */
export function StatTile({
  href,
  label,
  value,
  hint,
  icon,
  attention = false,
  className,
}: {
  href: string
  label: string
  value: ReactNode
  hint?: string
  icon?: ReactNode
  attention?: boolean
  className?: string
}) {
  return (
    <Link
      href={href}
      data-slot="stat-tile"
      className={cn(
        "group relative flex min-h-24 flex-col justify-between gap-2 overflow-hidden rounded-xl border bg-card p-4 transition-colors hover:border-primary focus-visible:border-primary",
        attention && "border-brand-gold/60 bg-brand-gold-soft/40",
        className
      )}
    >
      <span className="flex items-center justify-between gap-2 text-sm font-medium text-muted-foreground">
        {label}
        {icon && (
          <span aria-hidden="true" className="grid size-8 place-items-center rounded-lg bg-secondary text-primary [&_svg]:size-4">
            {icon}
          </span>
        )}
      </span>
      <span className="text-2xl font-bold tracking-tight text-brand-navy">{value}</span>
      {hint && <span className="text-xs text-muted-foreground">{hint}</span>}
    </Link>
  )
}
