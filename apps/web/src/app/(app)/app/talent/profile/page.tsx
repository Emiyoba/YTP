import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ProfileCompletion } from "@/components/talent/profile-completion";
import { buttonVariants } from "@/components/ui/button";
import { requireUser } from "@/lib/auth/session";
import { describeLanguage } from "@/lib/talent-labels";
import { getCertifications, getEducation, getProfileLanguages, getSkills, getTalentProfile } from "@/lib/talent-data";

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
  const [result, education, certifications, skills, languages] = await Promise.all([
    getTalentProfile(),
    getEducation(),
    getCertifications(),
    getSkills(),
    getProfileLanguages(),
  ]);
  if (result.status !== "ok") {
    return <FormMessage tone="error">Your profile could not be loaded. Try again shortly.</FormMessage>;
  }
  const { profile, completeness } = result.data;
  const educationList = education.status === "ok" ? education.data.data : [];
  const certificationList = certifications.status === "ok" ? certifications.data.data : [];
  const skillList = skills.status === "ok" ? skills.data.data : [];
  const languageList = languages.status === "ok" ? languages.data.data : [];
  const proficiency: Record<string, string> = { beginner: "Beginner", intermediate: "Intermediate", advanced: "Advanced", expert: "Expert" };

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
      <div className="space-y-6">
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

        <SummaryList
          id="summary-education"
          title="Education"
          href="/app/talent/profile/education"
          empty="No education added yet."
          items={educationList.map((e) => ({ id: e.id, primary: e.qualification, secondary: e.institution_name }))}
        />
        <SummaryList
          id="summary-certifications"
          title="Certifications (optional)"
          href="/app/talent/profile/certifications"
          empty="No certifications added yet."
          items={certificationList.map((c) => ({ id: c.id, primary: c.name, secondary: c.issuer }))}
        />
        <SummaryList
          id="summary-skills"
          title="Skills"
          href="/app/talent/profile/skills"
          empty="No skills added yet."
          items={skillList.map((s) => ({ id: s.id, primary: s.name, secondary: `${proficiency[s.proficiency] ?? s.proficiency}${s.is_top ? " (top skill)" : ""}` }))}
        />
        <SummaryList
          id="summary-languages"
          title="Languages"
          href="/app/talent/profile/languages"
          empty="No languages added yet."
          items={languageList.map((l) => ({ id: l.id, primary: l.name, secondary: `${describeLanguage(l)}${l.is_first_language ? " (first language)" : ""}` }))}
        />
      </div>
      <ProfileCompletion completeness={completeness} showAll />
    </div>
  );
}

function SummaryList({
  id,
  title,
  href,
  empty,
  items,
}: {
  id: string;
  title: string;
  href: string;
  empty: string;
  items: { id: string; primary: string; secondary: string }[];
}) {
  return (
    <section aria-labelledby={id} className="rounded-xl border bg-card p-5">
      <div className="flex items-baseline justify-between gap-3">
        <h2 id={id} className="font-semibold text-brand-navy">
          {title}
        </h2>
        <Link href={href} className="text-sm text-primary underline underline-offset-2">
          Manage
        </Link>
      </div>
      {items.length === 0 ? (
        <p className="mt-3 text-sm text-muted-foreground">{empty}</p>
      ) : (
        <ul className="mt-3 space-y-1 text-sm">
          {items.map((i) => (
            <li key={i.id}>
              <span className="font-medium">{i.primary}</span>, {i.secondary}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
