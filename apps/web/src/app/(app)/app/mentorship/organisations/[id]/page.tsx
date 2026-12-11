import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { DeclareThenReload } from "@/components/mentorship/declare-then-reload";
import { OrgDetailView } from "@/components/mentorship/mentorship-request-form";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { MenteeRequestsPayload, OrgDetail, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentoring organisation" };

/** One organisation's mentorship, as mentees see it (M7.4 §4.2, D-156), with the request form when it offers mentorship. */
export default function MentoringOrganisationPage({ params }: PageProps<"/app/mentorship/organisations/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Organisation params={params} />
    </Suspense>
  );
}

async function Organisation({ params }: { params: PageProps<"/app/mentorship/organisations/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/organisations/${id}` });
  const requests = await adminGet<MenteeRequestsPayload>("/mentorship/requests");
  if (requests.status === "ok" && !requests.data.adult_declared) return <DeclareThenReload />;
  const [org, topics] = await Promise.all([adminGet<{ data: OrgDetail }>(`/mentorship/organisations/${encodeURIComponent(id)}`), adminGet<{ data: Topic[] }>("/mentorship/topics")]);
  if (org.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={org.status === "ok" ? org.data.data.name : "Organisation"}
        intro={
          <Link href="/app/mentorship" className="text-primary underline underline-offset-2">
            Back to mentorship
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {org.status === "ok" && topics.status === "ok" && requests.status === "ok" ? (
          <OrgDetailView org={org.data.data} topics={topics.data.data} hasTalentProfile={requests.data.has_talent_profile} declared={requests.data.adult_declared} />
        ) : (
          <FormMessage tone="error">This organisation could not be loaded. Please reload the page.</FormMessage>
        )}
      </div>
    </>
  );
}
