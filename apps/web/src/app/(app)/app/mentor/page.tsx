import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorAffiliations } from "@/components/mentorship/mentor-affiliations";
import { MentorBookingSettings, type BookingSettings } from "@/components/mentorship/mentor-booking-settings";
import { MentorProfileEditor } from "@/components/mentorship/mentor-profile-editor";
import { MentorRequests } from "@/components/mentorship/mentor-requests";
import { MentorshipDashboard } from "@/components/mentorship/mentorship-dashboard";
import { MentorLibrary } from "@/components/mentorship/mentorship-library";
import { ModuleBuilder } from "@/components/mentorship/mentorship-modules";
import { FeedbackSummaryCard, MonitoringTransparency } from "@/components/mentorship/mentorship-monitoring";
import { MentorProgrammes } from "@/components/mentorship/mentorship-programmes";
import { GroupSessions } from "@/components/mentorship/mentorship-tools";
import { adminGet } from "@/lib/auth/admin-data";
import type { FeedbackSummary, MentorshipDashboardData, LibraryMeta, Material, MentorProfileState, MentorshipModule, ModulesMeta, MentorRequest, MentorshipRow, MyAffiliation, NamedRef, ProgrammeInvitation, ProgrammeOffer, SessionRow, Topic } from "@/lib/mentorship";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.mentor;

export const metadata: Metadata = { title: content.title };

/** The Mentor workspace (M7.2, M7.4, M7.5a, M7.5b, M7.6a, M7.6b, M7.7a, M7.10): the dashboard, requests, programmes, mentees, group sessions, the library, modules, the mentor's own profile and booking settings. */
export default function MentorWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="mentor" path="/app/mentor">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <MentorProfileLoader />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function MentorProfileLoader() {
  const [state, topics, languages, industries, affiliations, received, mentees, booking, zone, groups, library, modules, programmes, summary, dashboard] = await Promise.all([
    adminGet<{ data: MentorProfileState }>("/mentorship/mentor-profile"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: NamedRef[] }>("/reference/industries"),
    adminGet<{ data: MyAffiliation[]; limits: { per_mentor: number } }>("/mentorship/affiliations"),
    adminGet<{ data: MentorRequest[] }>("/mentorship/requests/received"),
    adminGet<{ data: MentorshipRow[]; capacity: { used: number; max: number } }>("/mentorship/mentorships?as=mentor"),
    adminGet<{ data: BookingSettings }>("/mentorship/mentor-profile/booking"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
    adminGet<{ data: SessionRow[] }>("/mentorship/group-sessions"),
    adminGet<{ data: Material[]; meta: LibraryMeta }>("/mentorship/library"),
    adminGet<{ data: MentorshipModule[]; meta: ModulesMeta }>("/mentorship/modules"),
    adminGet<{ data: { invitations: ProgrammeInvitation[]; offers: ProgrammeOffer[] } }>("/mentorship/programme-mentoring"),
    // M7.9b (T10): averages of mentees' private feedback, once enough have answered.
    adminGet<{ data: FeedbackSummary }>("/mentorship/feedback-summary"),
    // M7.10 (D-205): the mentor dashboard across all mentees.
    adminGet<{ data: MentorshipDashboardData }>("/mentorship/dashboard?as=mentor"),
  ]);
  if (state.status !== "ok" || topics.status !== "ok" || languages.status !== "ok" || industries.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
        <FormMessage tone="error">Your mentor profile could not be loaded. Please reload the page.</FormMessage>
      </div>
    );
  }
  return (
    <>
      {received.status === "ok" && mentees.status === "ok" && (
        <div className="mx-auto w-full max-w-3xl space-y-6 px-4 pt-10 sm:px-6">
          {dashboard.status === "ok" && <MentorshipDashboard data={dashboard.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"} />}
          <div id="mentor-requests"><MentorRequests initial={received.data.data} mentorships={mentees.data.data} capacity={mentees.data.capacity} /></div>
          {programmes.status === "ok" && <div id="mentor-programmes"><MentorProgrammes initial={programmes.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : undefined} /></div>}
          <div id="mentor-group-sessions">
            <GroupSessions
              timeZone={zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"}
              mentees={mentees.data.data.filter((m) => m.role === "mentor" && m.status === "active")}
              initial={groups.status === "ok" ? groups.data.data : []}
            />
          </div>
          {library.status === "ok" && <div id="mentor-library"><MentorLibrary initial={library.data.data} meta={library.data.meta} topics={topics.data.data} /></div>}
          {modules.status === "ok" && <div id="mentor-modules"><ModuleBuilder initial={modules.data.data} meta={modules.data.meta} /></div>}
          <div id="mentor-feedback" className="space-y-6">
            {summary.status === "ok" && <FeedbackSummaryCard summary={summary.data.data} />}
            <MonitoringTransparency role="mentor" />
          </div>
        </div>
      )}
      <div id="mentor-profile"><MentorProfileEditor initial={state.data.data} topics={topics.data.data} languages={languages.data.data} industries={industries.data.data} /></div>
      {booking.status === "ok" && (
        <div id="mentor-booking" className="mx-auto w-full max-w-3xl px-4 pb-6 sm:px-6">
          <MentorBookingSettings initial={booking.data.data} />
        </div>
      )}
      {affiliations.status === "ok" && (
        <div id="mentor-organisations" className="mx-auto w-full max-w-3xl px-4 pb-10 sm:px-6">
          <MentorAffiliations initial={affiliations.data.data} limit={affiliations.data.limits.per_mentor} />
        </div>
      )}
    </>
  );
}
