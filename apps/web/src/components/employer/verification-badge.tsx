import { Badge } from "@/components/ui/badge";
import type { Organisation } from "@/lib/auth/types";
import { VERIFICATION_LABELS, formatDay } from "@/lib/organisations";

/**
 * An organisation's verification status (M3.2). Publicly only "Verified organisation" with the date is
 * shown, or nothing (`publicOnly`); the wording never implies that YTP vouches for individual postings.
 */
export function VerificationBadge({ verification, publicOnly = false }: { verification: Organisation["verification"]; publicOnly?: boolean }) {
  if (verification.status === "verified" && verification.verified_at) {
    return (
      <Badge variant="outline" className="border-emerald-600 text-emerald-800 dark:text-emerald-300">
        Verified organisation · since {formatDay(verification.verified_at)}
      </Badge>
    );
  }
  if (publicOnly) return null;
  return (
    <Badge variant={verification.status === "rejected" || verification.status === "suspended" ? "destructive" : "outline"}>
      {VERIFICATION_LABELS[verification.status]}
    </Badge>
  );
}
