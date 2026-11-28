import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ProfileCompletion } from "@/components/talent/profile-completion";
import { buttonVariants } from "@/components/ui/button";
import { requireUser } from "@/lib/auth/session";
import { getTalentProfile } from "@/lib/talent-data";

export const metadata: Metadata = { title: "My Talent Profile" };

export default function TalentProfilePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Summary />
    </Suspense>
  );
}

async function Summary() {
  await requireUser({ next: "/app/talent/profile" });
  const result = await getTalentProfile();
  if (result.status !== "ok") {
    return <FormMessage tone="error">Your profile could not be loaded. Try again shortly.</FormMessage>;
  }
  const { profile, completeness } = result.data;

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
      <section aria-labelledby="summary-heading" className="rounded-xl border bg-card p-5">
        <h2 id="summary-heading" className="font-semibold text-brand-navy">
          Personal profile
        </h2>
        {profile ? (
          <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
            <dt className="text-muted-foreground">Headline</dt>
            <dd>{profile.headline ?? "Not added yet"}</dd>
            <dt className="text-muted-foreground">Location</dt>
            <dd>{[profile.town, profile.province?.name].filter(Boolean).join(", ") || "Not added yet"}</dd>
            <dt className="text-muted-foreground">Visibility</dt>
            <dd>{profile.visibility === "private" ? "Private" : "Agreed to employer discovery (not active yet)"}</dd>
          </dl>
        ) : (
          <p className="mt-3 text-sm">You have not saved a profile yet. Start with your career stage and availability.</p>
        )}
        <Link href="/app/talent/profile/personal" className={buttonVariants({ className: "mt-4" })}>
          {profile ? "Edit personal profile" : "Start your profile"}
        </Link>
      </section>
      <ProfileCompletion completeness={completeness} showAll />
    </div>
  );
}
