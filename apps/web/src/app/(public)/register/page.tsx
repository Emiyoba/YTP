import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { RegisterForm } from "@/components/auth/register-form";
import { SignedInRedirect } from "@/components/auth/signed-in-redirect";
import { AuthCard } from "@/components/site/auth-card";

export const metadata: Metadata = { title: "Register" };

export default function RegisterPage() {
  return (
    <AuthCard
      brand
      title="Create your account"
      description="Registration for young people is free."
      footer={
        <span>
          Already registered?{" "}
          <Link href="/login" className="font-medium text-primary hover:underline">
            Log in
          </Link>
        </span>
      }
    >
      <Suspense fallback={null}>
        <SignedInRedirect />
      </Suspense>
      <RegisterForm />
    </AuthCard>
  );
}
