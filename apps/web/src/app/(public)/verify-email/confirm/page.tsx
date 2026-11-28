import type { Metadata } from "next";
import { Suspense } from "react";

import { VerifyEmailConfirm } from "@/components/auth/verification";
import { AuthCard } from "@/components/site/auth-card";

export const metadata: Metadata = { title: "Confirm your email", robots: { index: false } };

export default function VerifyEmailConfirmPage() {
  return (
    <AuthCard title="Email confirmation" description="Confirming the link from your email.">
      <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
        <VerifyEmailConfirm />
      </Suspense>
    </AuthCard>
  );
}
