import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { DeclareThenReload } from "@/components/mentorship/declare-then-reload";
import { MentorDetailView } from "@/components/mentorship/mentorship-request-form";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { MenteeRequestsPayload, MentorDetail, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentor" };

/** One mentor, as mentees see them (M7.4 §4.2, D-156), with the request form. */
export default function MentorPage({ params }: PageProps<"/app/mentorship/mentors/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Mentor params={params} />
    </Suspense>
  );
}

async function Mentor({ params }: { params: PageProps<"/app/mentorship/mentors/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/mentors/${id}` });
  const requests = await adminGet<MenteeRequestsPayload>("/mentorship/requests");
  if (requests.status === "ok" && !requests.data.adult_declared) return <DeclareThenReload />;
  const [mentor, topics] = await Promise.all([adminGet<{ data: MentorDetail }>(`/mentorship/mentors/${encodeURIComponent(id)}`), adminGet<{ data: Topic[] }>("/mentorship/topics")]);
  if (mentor.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={mentor.status === "ok" ? mentor.data.data.display_name : "Mentor"}
        intro={
          <Link href="/app/mentorship" className="text-primary underline underline-offset-2">
            Back to mentorship
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {mentor.status === "ok" && topics.status === "ok" && requests.status === "ok" ? (
          <MentorDetailView mentor={mentor.data.data} topics={topics.data.data} hasTalentProfile={requests.data.has_talent_profile} declared={requests.data.adult_declared} />
        ) : (
          <FormMessage tone="error">This mentor could not be loaded. Please reload the page.</FormMessage>
        )}
      </div>
    </>
  );
}
