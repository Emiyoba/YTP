import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { ApplyForm } from "@/components/applications/apply-form";
import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import type { ApplyOptions } from "@/lib/auth/types";
import { requireUser } from "@/lib/auth/session";

export const metadata: Metadata = { title: "Apply" };

/** Apply for an opportunity (M3.5). Access is checked by the talent layout. */
export default function ApplyPage({ params }: PageProps<"/app/talent/jobs/apply/[postingId]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Apply params={params} />
    </Suspense>
  );
}

async function Apply({ params }: { params: PageProps<"/app/talent/jobs/apply/[postingId]">["params"] }) {
  const { postingId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(postingId)) notFound();
  await requireUser({ next: `/app/talent/jobs/apply/${postingId}` });
  const result = await adminGet<{ data: ApplyOptions }>(`/me/applications/options?posting=${encodeURIComponent(postingId)}`);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") return <FormMessage tone="error">This opportunity could not be loaded. Try again shortly.</FormMessage>;
  const options = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={`Apply: ${options.posting.title}`}
        intro={
          <>
            {options.posting.organisation.name} ·{" "}
            <Link href={`/opportunities/${options.posting.id}`} className="text-primary underline underline-offset-2">
              View the opportunity
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {options.already_applied ? (
          <FormMessage tone="info">
            You have already applied.{" "}
            <Link href={`/app/talent/jobs/applications/${options.already_applied}`} className="underline underline-offset-2">
              See your application
            </Link>
          </FormMessage>
        ) : options.posting.status !== "open" ? (
          <FormMessage tone="info">This opportunity is closed.</FormMessage>
        ) : (
          <ApplyForm options={options} />
        )}
      </div>
    </>
  );
}
