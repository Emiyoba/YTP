"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button, buttonVariants } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import { STATUS_LABELS, statusTone, type PaymentDetail } from "@/lib/payments";
import { cn } from "@/lib/utils";

const HISTORY_LABELS: Record<string, string> = {
  started: "Payment started",
  succeeded: "Payment confirmed",
  failed: "Payment failed",
  cancelled: "Payment cancelled",
  expired: "Payment expired",
};

/** Under the API's limit of 10 checks a minute. */
const CHECK_EVERY_MS = 8000;
const STOP_AFTER_MS = 120_000;

/**
 * One payment's status (M4.6, D-122). While it is being verified, YTP asks the provider again every few
 * seconds for two minutes; the person can also check again. "Successful" appears only when the API
 * says so: never from what the browser was told by a payment page.
 */
export function PaymentStatusView({ initial, base }: { initial: PaymentDetail; base: string }) {
  const [payment, setPayment] = useState(initial);
  const [checking, setChecking] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const started = useRef(0);

  const check = useCallback(async () => {
    setChecking(true);
    setError(null);
    try {
      const res = await api.post<{ data: PaymentDetail }>(`/me/payments/${initial.id}/verify`);
      setPayment(res.data);
    } catch (e) {
      setError(describeError(e));
    } finally {
      setChecking(false);
    }
  }, [initial.id]);

  const pending = payment.status === "pending";
  useEffect(() => {
    if (!pending) return;
    started.current = Date.now();
    const timer = window.setInterval(() => {
      if (Date.now() - started.current > STOP_AFTER_MS) {
        window.clearInterval(timer);
        return;
      }
      void check();
    }, CHECK_EVERY_MS);
    return () => window.clearInterval(timer);
  }, [pending, check]);

  return (
    <div className="space-y-6">
      <section aria-labelledby="status-heading" aria-live="polite" className="space-y-4 rounded-xl border bg-card p-6">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 id="status-heading" className="text-sm font-medium text-muted-foreground">
              Status
            </h2>
            <p className="mt-1 text-2xl font-semibold text-brand-navy">{STATUS_LABELS[payment.status]}</p>
          </div>
          <div className="text-right">
            <p className="text-2xl font-semibold tabular-nums">{payment.display_amount}</p>
            <p className="text-sm text-muted-foreground">
              {payment.details.package_name}
              {payment.details.credits ? ` · ${payment.details.credits} credits` : ""}
            </p>
          </div>
        </div>
        <FormMessage tone={statusTone(payment.status)}>{payment.message}</FormMessage>
        <dl className="grid gap-2 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-muted-foreground">Reference</dt>
            <dd className="font-mono">{payment.reference}</dd>
          </div>
          {payment.details.billing_country && (
            <div>
              <dt className="text-muted-foreground">Paying from</dt>
              <dd>{payment.details.billing_country}</dd>
            </div>
          )}
        </dl>
        <div className="flex flex-wrap gap-3">
          {pending && (
            <Button type="button" variant="outline" onClick={() => void check()} disabled={checking} className="min-h-11">
              {checking ? "Checking…" : "Check again"}
            </Button>
          )}
          <Link href={base} className={cn(buttonVariants({ variant: pending ? "ghost" : "default" }), "min-h-11 px-5")}>
            Back to credits and payments
          </Link>
        </div>
        {error && <FormMessage tone="error">{error}</FormMessage>}
      </section>

      <section aria-labelledby="timeline-heading" className="space-y-2">
        <h2 id="timeline-heading" className="text-lg font-semibold text-brand-navy">
          What happened
        </h2>
        <ol className="space-y-1 text-sm">
          {payment.history.map((h, i) => (
            <li key={`${h.what}-${i}`}>
              <span className="font-medium">{HISTORY_LABELS[h.what] ?? h.what}</span>{" "}
              <span className="text-muted-foreground">
                {new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(new Date(h.at))}
              </span>
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
