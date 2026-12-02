import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CvEditor, type ProfileItems } from "@/components/talent/cv-editor";
import { CvUploaded } from "@/components/talent/cv-uploaded";
import { requireUser } from "@/lib/auth/session";
import {
  getCertifications,
  getCv,
  getCvPreview,
  getEducation,
  getExperiences,
  getLinks,
  getProfileLanguages,
  getProjects,
  getReferees,
  getSkills,
} from "@/lib/talent-data";

export const metadata: Metadata = { title: "CV" };

/** One CV: the editor for a CV built from the profile, or the versions of an uploaded CV (D-094). */
export default function CvPage({ params }: PageProps<"/app/talent/cvs/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Cv params={params} />
    </Suspense>
  );
}

async function Cv({ params }: { params: PageProps<"/app/talent/cvs/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/talent/cvs/${id}` });
  const result = await getCv(id);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This CV could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const cv = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={cv.title}
        intro={
          <Link href="/app/talent/cvs" className="text-primary underline underline-offset-2">
            Back to My CVs
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6">{cv.kind === "built" ? <Built id={id} cv={cv} /> : <CvUploaded initial={cv} />}</div>
    </>
  );
}

async function Built({ id, cv }: { id: string; cv: Parameters<typeof CvEditor>[0]["cv"] }) {
  const [preview, experiences, education, certifications, skills, languages, projects, links, referees] = await Promise.all([
    getCvPreview(id),
    getExperiences(),
    getEducation(),
    getCertifications(),
    getSkills(),
    getProfileLanguages(),
    getProjects(),
    getLinks(),
    getReferees(),
  ]);
  if (preview.status !== "ok") return <FormMessage tone="error">The preview could not be loaded. Try again shortly.</FormMessage>;
  const data = <T,>(r: { status: string; data?: { data: T[] } }) => (r.status === "ok" && r.data ? r.data.data : []);

  const items: ProfileItems = {
    experience: data(experiences).map((e) => ({ id: e.id, label: `${e.title} — ${e.organisation}` })),
    education: data(education).map((e) => ({ id: e.id, label: `${e.qualification}, ${e.institution_name}` })),
    certifications: data(certifications).map((c) => ({ id: c.id, label: `${c.name} (${c.issuer})` })),
    skills: data(skills).map((s) => ({ id: s.id, label: s.name })),
    languages: data(languages).map((l) => ({ id: l.id, label: l.name })),
    projects: data(projects).map((p) => ({ id: p.id, label: p.title })),
    links: data(links).map((l) => ({ id: l.id, label: l.label })),
    referees: data(referees).map((r) => ({ id: r.id, label: [r.full_name, r.organisation].filter(Boolean).join(", ") })),
  };

  return <CvEditor cv={cv} items={items} initialPreview={preview.data.data} />;
}
