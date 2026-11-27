import type { Metadata } from "next";
import Link from "next/link";

import { AuthCard } from "@/components/site/auth-card";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export const metadata: Metadata = { title: "Log in" };

export default function LoginPage() {
  return (
    <AuthCard
      title="Log in"
      description="Access your Youth Talent Portal account."
      footer={
        <span>
          New here?{" "}
          <Link href="/register" className="font-medium text-primary hover:underline">
            Create an account
          </Link>
        </span>
      }
    >
      <form aria-label="Log in" noValidate>
        <fieldset disabled className="space-y-4">
          <div className="space-y-1.5">
            <Label htmlFor="email">Email address</Label>
            <Input id="email" name="email" type="email" autoComplete="email" className="h-10" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="password">Password</Label>
            <Input id="password" name="password" type="password" autoComplete="current-password" className="h-10" />
          </div>
          <Button type="submit" size="lg" className="h-10 w-full">
            Log in
          </Button>
        </fieldset>
      </form>
    </AuthCard>
  );
}
