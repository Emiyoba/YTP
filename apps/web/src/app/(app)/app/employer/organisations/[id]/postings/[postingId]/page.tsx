import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { PostingActions } from "@/components/employer/posting-actions";
import { PostingForm } from "@/components/employer/posting-form";
import { RepostActions } from "@/components/employer/repost-actions";
import { FormMessage } from "@/components/forms/form-parts";
import type { Posting } from "@/lib/auth/types";
import { getPosting } from "@/lib/employer-data";
import { EDUCATION_LEVELS, EMPLOYMENT_TYPES, EXPERIENCE_LEVELS, PAY_PERIODS, WORK_ARRANGEMENTS } from "@/lib/postings";
import { getReference } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Posting" };

/** One posting (M3.3): its status and lifecycle, and the form for those who may change it. */
export default function PostingPage({ params }: PageProps<"/app/employer/organisations/[id]/postings/[postingId]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <PostingView params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

const label = (list: { value: string; label: string }[], value: string | null) => list.find((o) => o.value === value)?.label ?? "—";

async function PostingView({ params }: { params: PageProps<"/app/employer/organisations/[id]/postings/[postingId]">["params"] }) {
  const { id, postingId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id) || !/^[0-9a-f-]{36}$/i.test(postingId)) notFound();
  const result = await getPosting(id, postingId);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This posting could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const posting = result.data.data;
  const editable = posting.can_manage && (posting.status === "draft" || posting.status === "published");
  const provinces = editable ? await getReference("provinces") : null;

  return (
    <>
      <WorkspaceHeading
        title={posting.title}
        intro={
          <Link href={`/app/employer/organisations/${id}/postings`} className="text-primary underline underline-offset-2">
            Back to postings
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="postings" />
        <PostingActions organisationId={id} posting={posting} canPublish={result.data.can_publish} />
        <RepostActions organisationId={id} posting={posting} />
        {editable ? (
          <PostingForm organisationId={id} posting={posting} provinces={provinces?.status === "ok" ? provinces.data.data : []} />
        ) : (
          <Summary posting={posting} />
        )}
      </div>
    </>
  );
}

function Summary({ posting }: { posting: Posting }) {
  const pay =
    posting.pay_min === null
      ? posting.is_paid === false
        ? "Unpaid"
        : "—"
      : `ZMW ${posting.pay_min.toLocaleString("en-GB")}${posting.pay_max ? `–${posting.pay_max.toLocaleString("en-GB")}` : ""} ${label(PAY_PERIODS, posting.pay_period)}`;
  return (
    <section aria-labelledby="summary-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
      <h2 id="summary-heading" className="font-semibold text-brand-navy">
        Details
      </h2>
      {posting.description && <p className="whitespace-pre-line">{posting.description}</p>}
      <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-[12rem_1fr]">
        <dt className="text-muted-foreground">Responsibilities</dt>
        <dd className="whitespace-pre-line">{posting.responsibilities ?? "—"}</dd>
        <dt className="text-muted-foreground">Requirements</dt>
        <dd className="whitespace-pre-line">{posting.requirements ?? "—"}</dd>
        <dt className="text-muted-foreground">Qualification</dt>
        <dd>{label(EDUCATION_LEVELS, posting.education_level)}</dd>
        <dt className="text-muted-foreground">Experience</dt>
        <dd>{label(EXPERIENCE_LEVELS, posting.experience_level)}</dd>
        <dt className="text-muted-foreground">Location</dt>
        <dd>
          {label(WORK_ARRANGEMENTS, posting.work_arrangement)}
          {[posting.town, posting.province?.name].filter(Boolean).length > 0 && ` · ${[posting.town, posting.province?.name].filter(Boolean).join(", ")}`}
        </dd>
        <dt className="text-muted-foreground">Employment type</dt>
        <dd>{label(EMPLOYMENT_TYPES, posting.employment_type)}</dd>
        <dt className="text-muted-foreground">{posting.type === "internship" ? "Stipend" : "Pay"}</dt>
        <dd>{pay}</dd>
        {posting.skills.length > 0 && (
          <>
            <dt className="text-muted-foreground">Skills</dt>
            <dd>{posting.skills.map((s) => s.name).join(", ")}</dd>
          </>
        )}
      </dl>
    </section>
  );
}
