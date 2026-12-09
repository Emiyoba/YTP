import Link from "next/link";

import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { maySeePrices } from "@/lib/finance";
import { cn } from "@/lib/utils";

/** Links between the finance pages the staff member may open (M4.6, D-122). */
export function FinanceNav({ user, current }: { user: SessionUser; current: "payments" | "requests" | "packages" | "reconciliation" | "allowances" }) {
  const links = [
    { key: "payments", href: "/app/admin/finance", label: "Payments", allowed: hasPermission(user, "payments.view_all") },
    { key: "requests", href: "/app/admin/finance/requests", label: "Requests to approve", allowed: hasPermission(user, "payments.view_all") },
    { key: "packages", href: "/app/admin/finance/packages", label: "Packages and prices", allowed: maySeePrices(user) },
    { key: "reconciliation", href: "/app/admin/finance/reconciliation", label: "Reconciliation", allowed: hasPermission(user, "finance.reconcile") },
    { key: "allowances", href: "/app/admin/finance/entitlements", label: "Allowances", allowed: hasPermission(user, "entitlements.view") },
  ].filter((l) => l.allowed);
  return (
    <nav aria-label="Finance" className="flex flex-wrap gap-2">
      {links.map((l) => (
        <Link
          key={l.key}
          href={l.href}
          aria-current={l.key === current ? "page" : undefined}
          className={cn("inline-flex min-h-11 items-center rounded-full border px-4 text-sm", l.key === current ? "border-primary bg-secondary font-medium" : "hover:bg-secondary/60")}
        >
          {l.label}
        </Link>
      ))}
    </nav>
  );
}
