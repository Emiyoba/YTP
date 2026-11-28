import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { PersonalProfileForm } from "@/components/talent/personal-profile-form";
import { requireUser } from "@/lib/auth/session";
import { getReference, getTalentProfile } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Personal profile" };

export default function PersonalProfilePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Personal />
    </Suspense>
  );
}

async function Personal() {
  await requireUser({ next: "/app/talent/profile/personal" });
  const [profile, provinces, industries] = await Promise.all([
    getTalentProfile(),
    getReference("provinces"),
    getReference("industries"),
  ]);
  if (profile.status !== "ok" || provinces.status !== "ok" || industries.status !== "ok") {
    return <FormMessage tone="error">Your profile could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="personal-heading" className="max-w-3xl">
      <h2 id="personal-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Personal profile
      </h2>
      <PersonalProfileForm
        profile={profile.data.profile}
        provinces={provinces.data.data}
        industries={industries.data.data}
      />
    </section>
  );
}
