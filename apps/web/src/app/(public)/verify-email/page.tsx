import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";

import { LogoutButton, ResendVerificationButton } from "@/components/auth/verification";
import { AuthCard } from "@/components/site/auth-card";
import { homeFor } from "@/lib/auth/routing";
import { requireUser } from "@/lib/auth/session";

export const metadata: Metadata = { title: "Confirm your email", robots: { index: false } };

export default function VerifyEmailPage() {
  return (
    <AuthCard
      title="Confirm your email address"
      description="We need to confirm your email address before you can open your workspace."
    >
      <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
        <VerifyEmailNotice />
      </Suspense>
    </AuthCard>
  );
}

async function VerifyEmailNotice() {
  const user = await requireUser({ allowUnverified: true, next: "/verify-email" });
  if (user.email_verified) redirect(homeFor(user));

  return (
    <div className="space-y-4">
      <p className="text-sm">
        We sent a confirmation link to <span className="font-medium">{user.email}</span>. Open it to continue. The
        link expires after 60 minutes.
      </p>
      <ResendVerificationButton />
      <LogoutButton variant="ghost" className="w-full" />
    </div>
  );
}
