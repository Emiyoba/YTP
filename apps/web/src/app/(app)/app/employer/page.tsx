import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { NotificationsOverview } from "@/components/app/notifications-page";
import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { InvitationsPanel } from "@/components/employer/invitations-panel";
import { VerificationBadge } from "@/components/employer/verification-badge";
import { OrganisationMark } from "@/components/opportunities/organisation-mark";
import { FormMessage } from "@/components/forms/form-parts";
import { buttonVariants } from "@/components/ui/button";
import { getMyInvitations, getOrganisations } from "@/lib/employer-data";
import { paymentsEnabled } from "@/lib/payments";
import { ROLE_NAMES, typeLabel } from "@/lib/organisations";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.employer;

export const metadata: Metadata = { title: content.title };

/** The Employer workspace (M3.1, D-102): the person's organisations and invitations to join others. */
export default function EmployerWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <Organisations payments={paymentsEnabled(user)} />
            <PlannedFeatures items={content.planned} />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Organisations({ payments }: { payments: boolean }) {
  const [organisations, invitations] = await Promise.all([getOrganisations(), getMyInvitations()]);

  return (
    <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-10 sm:px-6">
      <NotificationsOverview workspace="employer" />
      {payments && (
        <Link href="/app/employer/wallet" className="flex min-h-11 items-center justify-between rounded-xl border bg-card px-5 py-4 hover:border-primary">
          <span className="font-medium text-brand-navy">Credits and payments</span>
          <span className="text-sm text-muted-foreground">Your balance, purchases and payments</span>
        </Link>
      )}
      {invitations.status === "ok" && <InvitationsPanel initial={invitations.data.data} canAccept={invitations.data.can_accept} />}
      <section aria-labelledby="orgs-heading" className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 id="orgs-heading" className="text-lg font-semibold text-brand-navy">
            Your organisations
          </h2>
          {organisations.status === "ok" && organisations.data.data.length < organisations.data.limit && (
            <Link href="/app/employer/organisations/new" className={buttonVariants({ className: "min-h-11" })}>
              Create an organisation
            </Link>
          )}
        </div>
        {organisations.status !== "ok" ? (
          <FormMessage tone="error">Your organisations could not be loaded. Try again shortly.</FormMessage>
        ) : organisations.data.data.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No organisation yet</p>
            <p className="mt-1 text-sm text-muted-foreground">
              Create your organisation&apos;s profile, or accept an invitation from a colleague who already created it.
            </p>
          </div>
        ) : (
          <ul className="grid gap-4 sm:grid-cols-2" aria-label="Your organisations">
            {organisations.data.data.map((o) => (
              <li key={o.id}>
                <Link href={`/app/employer/organisations/${o.id}`} className="block rounded-xl border bg-card p-5 transition-colors hover:border-primary">
                  <div className="flex items-center gap-3">
                    <OrganisationMark organisation={{ name: o.name, logo_url: o.logo?.status === "ready" ? o.logo.url : null }} />
                    <h3 className="font-semibold break-words text-brand-navy">{o.name}</h3>
                  </div>
                  <p className="mt-1 text-sm text-muted-foreground">
                    {typeLabel(o.type)} · You are {o.my_role === "owner" ? "an owner" : "a recruiter"}
                  </p>
                  <p className="mt-1 text-xs text-muted-foreground">{[o.town, o.province?.name].filter(Boolean).join(", ") || ROLE_NAMES[o.my_role]}</p>
                  <div className="mt-2">
                    <VerificationBadge verification={o.verification} />
                  </div>
                </Link>
              </li>
            ))}
          </ul>
        )}
        {organisations.status === "ok" && organisations.data.data.length >= organisations.data.limit && (
          <p className="text-sm">You belong to the most organisations possible ({organisations.data.limit}).</p>
        )}
      </section>
    </div>
  );
}
