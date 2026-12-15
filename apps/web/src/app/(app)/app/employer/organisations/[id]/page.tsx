import { BadgeCheckIcon, BriefcaseIcon, FilePenLineIcon, InboxIcon } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { VerificationBadge } from "@/components/employer/verification-badge";
import { FormMessage } from "@/components/forms/form-parts";
import { buttonVariants } from "@/components/ui/button";
import { StatTile } from "@/components/ui/stat-tile";
import { getOrganisation, getOrganisationCounts } from "@/lib/employer-data";
import { typeLabel, VERIFICATION_LABELS } from "@/lib/organisations";

export const metadata: Metadata = { title: "Organisation" };

/**
 * One organisation's Overview (U7a, D-220, V2): what waits for it, in real counts from existing endpoints, and
 * the way to each section. The details form moved to `/profile`; the sections are in the sidebar.
 */
export default function OrganisationOverviewPage({ params }: PageProps<"/app/employer/organisations/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Overview params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Overview({ params }: { params: PageProps<"/app/employer/organisations/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [result, counts] = await Promise.all([getOrganisation(id), getOrganisationCounts(id)]);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const organisation = result.data.data;
  const isOwner = organisation.my_role === "owner";
  const base = `/app/employer/organisations/${organisation.id}`;
  const verified = organisation.verification.status === "verified";
  const waiting = counts?.waiting ?? null;

  return (
    <>
      <WorkspaceHeading
        title={organisation.name}
        intro={
          <>
            {typeLabel(organisation.type)} · You are {isOwner ? "an owner" : "a recruiter"}.{" "}
            <Link href="/app/employer" className="text-primary underline underline-offset-2">
              Back to your organisations
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        {organisation.suspended && (
          <FormMessage tone="error">
            YTP has suspended this organisation. It is hidden from the public, cannot publish and receives no new applications.{" "}
            <Link href={`${base}/notices`} className="underline underline-offset-2">
              See the reason and ask for a review
            </Link>
          </FormMessage>
        )}
        <section aria-label="This organisation at a glance" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <StatTile
            href={`${base}/postings`}
            label="Applications waiting"
            value={waiting ?? "—"}
            hint={waiting === null ? "Could not be counted just now" : waiting > 0 ? (isOwner ? "Sent or under review" : "On your postings, sent or under review") : "Nothing waits for you"}
            icon={<InboxIcon />}
            attention={!!waiting}
          />
          <StatTile
            href={`${base}/postings`}
            label="Open postings"
            value={counts?.open ?? "—"}
            hint={counts ? "Open to applicants now" : "Could not be counted just now"}
            icon={<BriefcaseIcon />}
          />
          <StatTile
            href={`${base}/postings`}
            label="Drafts"
            value={counts?.drafts ?? "—"}
            hint={verified ? "Not yet published" : "Publishing opens once verified"}
            icon={<FilePenLineIcon />}
          />
          <StatTile
            href={`${base}/verification`}
            label="Verification"
            value={<span className="text-lg">{VERIFICATION_LABELS[organisation.verification.status]}</span>}
            hint={verified ? "You can publish" : "Needed before publishing"}
            icon={<BadgeCheckIcon />}
            attention={!verified}
          />
        </section>

        <section aria-labelledby="org-next-heading" className="rounded-xl border bg-card p-5">
          <h2 id="org-next-heading" className="font-semibold text-brand-navy">
            Next steps
          </h2>
          <div className="mt-3">
            <VerificationBadge verification={organisation.verification} />
          </div>
          <div className="mt-4 flex flex-wrap gap-3">
            <Link href={`${base}/postings/new`} className={buttonVariants({ className: "min-h-11" })}>
              New posting
            </Link>
            <Link href={`${base}/profile`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
              {isOwner ? "Edit the profile" : "See the profile"}
            </Link>
            <Link href={`${base}/members`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
              Members
            </Link>
          </div>
        </section>
      </div>
    </>
  );
}
