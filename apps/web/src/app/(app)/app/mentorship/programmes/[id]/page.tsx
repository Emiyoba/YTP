import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { DeclareThenReload } from "@/components/mentorship/declare-then-reload";
import { ProgrammeView } from "@/components/mentorship/mentorship-programmes";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { MenteeRequestsPayload, ProgrammeDetail } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship programme" };

/** One mentorship programme, as mentees see it, with the application form while it takes applications (M7.7a §4.2, D-179). */
export default function MentorshipProgrammePage({ params }: PageProps<"/app/mentorship/programmes/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Programme params={params} />
    </Suspense>
  );
}

async function Programme({ params }: { params: PageProps<"/app/mentorship/programmes/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/programmes/${id}` });
  const requests = await adminGet<MenteeRequestsPayload>("/mentorship/requests");
  if (requests.status === "ok" && !requests.data.adult_declared) return <DeclareThenReload />;
  const programme = await adminGet<{ data: ProgrammeDetail }>(`/mentorship/programmes/${encodeURIComponent(id)}`);
  if (programme.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={programme.status === "ok" ? programme.data.data.title : "Programme"}
        intro={
          <Link href="/app/mentorship" className="text-primary underline underline-offset-2">
            Back to mentorship
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {programme.status === "ok" ? (
          <ProgrammeView initial={programme.data.data} />
        ) : (
          <FormMessage tone="error">This programme could not be loaded. Please reload the page.</FormMessage>
        )}
      </div>
    </>
  );
}
