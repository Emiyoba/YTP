import type { Metadata } from "next";
import { Building2Icon, IdCardIcon, InboxIcon, UsersIcon } from "lucide-react";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { MentorHashForward } from "@/components/mentorship/mentor-hash-forward";
import { DEFAULT_ZONE } from "@/components/mentorship/mentor-page";
import { MentorshipDashboard } from "@/components/mentorship/mentorship-dashboard";
import { StatTile } from "@/components/ui/stat-tile";
import { adminGet } from "@/lib/auth/admin-data";
import { STATUS_LABEL, type MentorProfileState, type MentorRequest, type MentorshipDashboardData, type MentorshipRow, type MyAffiliation, type ProgrammeInvitation, type ProgrammeOffer } from "@/lib/mentorship";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.mentor;

export const metadata: Metadata = { title: content.title };

/**
 * The Mentor workspace overview (U5, D-215): what waits for the mentor, as real counts linking to each page,
 * then the M7.10 dashboard. Every other feature has its own page in the sidebar.
 */
export default function MentorWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="mentor" path="/app/mentor">
        {(user) => (
          <>
            <MentorHashForward />
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <Suspense fallback={<WorkspaceLoading />}>
              <OverviewLoader />
            </Suspense>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function OverviewLoader() {
  const [state, received, mentees, programmes, affiliations, dashboard, zone] = await Promise.all([
    adminGet<{ data: MentorProfileState }>("/mentorship/mentor-profile"),
    adminGet<{ data: MentorRequest[] }>("/mentorship/requests/received"),
    adminGet<{ data: MentorshipRow[]; capacity: { used: number; max: number } }>("/mentorship/mentorships?as=mentor"),
    adminGet<{ data: { invitations: ProgrammeInvitation[]; offers: ProgrammeOffer[] } }>("/mentorship/programme-mentoring"),
    adminGet<{ data: MyAffiliation[] }>("/mentorship/affiliations"),
    adminGet<{ data: MentorshipDashboardData }>("/mentorship/dashboard?as=mentor"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);

  const profile = state.status === "ok" ? state.data.data.profile : null;
  const waiting = received.status === "ok" ? received.data.data.filter((r) => r.status === "pending").length : null;
  const capacity = mentees.status === "ok" ? mentees.data.capacity : null;
  const programmeWaiting =
    programmes.status === "ok"
      ? programmes.data.data.invitations.filter((i) => i.status === "invited").length + programmes.data.data.offers.length
      : null;
  const orgInvites = affiliations.status === "ok" ? affiliations.data.data.filter((a) => a.status === "invited").length : 0;

  return (
    <div className="mx-auto w-full max-w-5xl space-y-8 px-4 py-8 sm:px-6">
      {orgInvites > 0 && (
        <p role="status" className="rounded-xl border border-brand-gold/60 bg-brand-gold-soft/50 px-4 py-3 text-sm">
          {orgInvites === 1 ? "An organisation has invited you to mentor for it." : `${orgInvites} organisations have invited you to mentor for them.`}{" "}
          <Link href="/app/mentor/organisations" className="font-medium text-primary underline underline-offset-2">
            See the invitation{orgInvites === 1 ? "" : "s"}
          </Link>
        </p>
      )}

      <section aria-label="Your mentoring" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatTile
          href="/app/mentor/requests"
          label="Requests waiting"
          value={waiting ?? "—"}
          hint={waiting ? "Answer them within 7 days" : "Nothing to answer"}
          icon={<InboxIcon />}
          attention={!!waiting}
        />
        <StatTile
          href="/app/mentor/requests"
          label="Active mentees"
          value={capacity ? `${capacity.used} of ${capacity.max}` : "—"}
          hint={capacity && capacity.used >= capacity.max ? "You are full" : "Places you offer"}
          icon={<UsersIcon />}
        />
        <StatTile
          href="/app/mentor/programmes"
          label="Programme invitations"
          value={programmeWaiting ?? "—"}
          hint={programmeWaiting ? "Invitations and offers to answer" : "None waiting"}
          icon={<Building2Icon />}
          attention={!!programmeWaiting}
        />
        <StatTile
          href="/app/mentor/profile"
          label="Mentor profile"
          value={<span className="text-base">{profile ? STATUS_LABEL[profile.status] : "Not started"}</span>}
          hint={profile?.status === "published" ? "Mentees can find you" : "Finish and publish it"}
          icon={<IdCardIcon />}
          attention={!profile || profile.status === "draft"}
        />
      </section>

      {dashboard.status === "ok" && (
        <MentorshipDashboard data={dashboard.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : DEFAULT_ZONE} />
      )}
    </div>
  );
}
