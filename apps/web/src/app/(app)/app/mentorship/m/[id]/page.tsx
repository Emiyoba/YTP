import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import {
  WorkspaceHeading,
  WorkspaceLoading,
} from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorshipWorkView } from "@/components/mentorship/mentorship-work";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { MentorshipWork } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship" };

/** One mentorship, for its mentor and mentee (M7.5a, D-161). */
export default function MentorshipPage({
  params,
}: PageProps<"/app/mentorship/m/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Work params={params} />
    </Suspense>
  );
}

async function Work({
  params,
}: {
  params: PageProps<"/app/mentorship/m/[id]">["params"];
}) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/m/${id}` });
  const [work, zone] = await Promise.all([
    adminGet<{ data: MentorshipWork }>(
      `/mentorship/mentorships/${encodeURIComponent(id)}`,
    ),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);
  if (work.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={
          work.status === "ok"
            ? `Mentorship with ${work.data.data.other}`
            : "Mentorship"
        }
        intro={
          <Link
            href={
              work.status === "ok" && work.data.data.role === "mentor"
                ? "/app/mentor"
                : "/app/mentorship"
            }
            className="text-primary underline underline-offset-2"
          >
            Back to mentorship
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {work.status === "ok" ? (
          <MentorshipWorkView
            initial={work.data.data}
            timeZone={
              zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"
            }
          />
        ) : (
          <FormMessage tone="error">
            This mentorship could not be loaded. Please reload the page.
          </FormMessage>
        )}
      </div>
    </>
  );
}
