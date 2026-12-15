import type { Metadata } from "next";
import { PlusIcon } from "lucide-react";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ProfileCompletion } from "@/components/talent/profile-completion";
import { buttonVariants } from "@/components/ui/button";
import { requireUser } from "@/lib/auth/session";
import { describeLanguage, displayHost, experienceTypes, linkKinds, projectTypes } from "@/lib/talent-labels";
import {
  getCertifications,
  getEducation,
  getExperiences,
  getLinks,
  getProfileLanguages,
  getProjects,
  getSkills,
  getTalentProfile,
} from "@/lib/talent-data";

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
  const [result, education, certifications, skills, languages, experiences, projects, links] = await Promise.all([
    getTalentProfile(),
    getEducation(),
    getCertifications(),
    getSkills(),
    getProfileLanguages(),
    getExperiences(),
    getProjects(),
    getLinks(),
  ]);
  if (result.status !== "ok") {
    return <FormMessage tone="error">Your profile could not be loaded. Try again shortly.</FormMessage>;
  }
  const { profile, completeness } = result.data;
  const educationList = education.status === "ok" ? education.data.data : [];
  const certificationList = certifications.status === "ok" ? certifications.data.data : [];
  const skillList = skills.status === "ok" ? skills.data.data : [];
  const languageList = languages.status === "ok" ? languages.data.data : [];
  const experienceList = experiences.status === "ok" ? experiences.data.data : [];
  const projectList = projects.status === "ok" ? projects.data.data : [];
  const linkList = links.status === "ok" ? links.data.data : [];
  const labelOf = (list: readonly { value: string; label: string }[], value: string) => list.find((i) => i.value === value)?.label ?? value;
  const proficiency: Record<string, string> = { beginner: "Beginner", intermediate: "Intermediate", advanced: "Advanced", expert: "Expert" };
  const lists = [
    { id: "summary-education", title: "Education", add: "Add education", href: "/app/talent/profile/education",
      items: educationList.map((e) => ({ id: e.id, primary: e.qualification, secondary: e.institution_name })) },
    { id: "summary-experience", title: "Experience", add: "Add experience", href: "/app/talent/profile/experience",
      items: experienceList.map((e) => ({ id: e.id, primary: e.title, secondary: `${e.organisation} (${labelOf(experienceTypes, e.type)}${e.is_current ? ", current" : ""})` })) },
    { id: "summary-certifications", title: "Certifications (optional)", add: "Add a certification (optional)", href: "/app/talent/profile/certifications",
      items: certificationList.map((c) => ({ id: c.id, primary: c.name, secondary: c.issuer })) },
    { id: "summary-skills", title: "Skills", add: "Add skills", href: "/app/talent/profile/skills",
      items: skillList.map((s) => ({ id: s.id, primary: s.name, secondary: `${proficiency[s.proficiency] ?? s.proficiency}${s.is_top ? " (top skill)" : ""}` })) },
    { id: "summary-languages", title: "Languages", add: "Add languages", href: "/app/talent/profile/languages",
      items: languageList.map((l) => ({ id: l.id, primary: l.name, secondary: `${describeLanguage(l)}${l.is_first_language ? " (first language)" : ""}` })) },
    { id: "summary-projects", title: "Projects", add: "Add a project", href: "/app/talent/profile/projects",
      items: projectList.map((p) => ({ id: p.id, primary: p.title, secondary: labelOf(projectTypes, p.type) })) },
    { id: "summary-links", title: "Links", add: "Add a link", href: "/app/talent/profile/projects",
      items: linkList.map((l) => ({ id: l.id, primary: l.label, secondary: `${labelOf(linkKinds, l.kind)} (${displayHost(l.url)})` })) },
  ];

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

        {/* U6c (D-220): sections with entries get their own card; empty ones are listed once, under "Still to add". */}
        {lists.filter((l) => l.items.length > 0).map((l) => (
          <SummaryList key={l.id} {...l} />
        ))}
        {lists.some((l) => l.items.length === 0) && (
          <section aria-labelledby="summary-to-add" className="rounded-xl border border-dashed bg-card p-5">
            <h2 id="summary-to-add" className="font-semibold text-brand-navy">
              Still to add
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">Nothing added yet in these sections. Add what fits you; certifications are optional.</p>
            <ul className="mt-3 grid gap-1 sm:grid-cols-2">
              {lists
                .filter((l) => l.items.length === 0)
                .map((l) => (
                  <li key={l.id}>
                    <Link href={l.href} className="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary underline-offset-2 hover:underline">
                      <PlusIcon aria-hidden="true" className="size-4" />
                      {l.add}
                    </Link>
                  </li>
                ))}
            </ul>
          </section>
        )}
      </div>
      <ProfileCompletion completeness={completeness} showAll />
    </div>
  );
}

function SummaryList({
  id,
  title,
  href,
  items,
}: {
  id: string;
  title: string;
  href: string;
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
      <ul className="mt-3 space-y-1 text-sm">
        {items.map((i) => (
          <li key={i.id}>
            <span className="font-medium">{i.primary}</span>, {i.secondary}
          </li>
        ))}
      </ul>
    </section>
  );
}
