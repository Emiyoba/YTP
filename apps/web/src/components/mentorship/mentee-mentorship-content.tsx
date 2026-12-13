import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MenteeMentorship } from "@/components/mentorship/mentee-mentorship";
import { MentorshipDashboard } from "@/components/mentorship/mentorship-dashboard";
import { CheckinCards } from "@/components/mentorship/mentorship-monitoring";
import { MyProgrammes, ProgrammeFinder } from "@/components/mentorship/mentorship-programmes";
import { GroupSessions } from "@/components/mentorship/mentorship-tools";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { BlockRow, MenteeRequestsPayload, MentorshipDashboardData, MentorshipRow, MyProgrammeApplication, NamedRef, OpenCheckin, ProfileView, ProgrammeCard, SessionRow, Topic } from "@/lib/mentorship";

/**
 * The mentee's mentorship content (M7.4 §4.5, D-156), shared by /app/mentorship and the Talent workspace
 * section /app/talent/mentorship (as account settings are, D-031). Render inside <Suspense>: it reads the session.
 */
export async function MenteeMentorshipContent({ next }: { next: string }) {
  await requireUser({ next });
  const [requests, mentorships, views, blocks, topics, languages, industries, zone, groups, programmes, myProgrammes, checkins, dashboard] = await Promise.all([
    adminGet<MenteeRequestsPayload>("/mentorship/requests"),
    adminGet<{ data: MentorshipRow[] }>("/mentorship/mentorships"),
    adminGet<{ data: ProfileView[] }>("/mentorship/profile-views"),
    adminGet<{ data: BlockRow[] }>("/mentorship/blocks"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: NamedRef[] }>("/reference/industries"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
    adminGet<{ data: SessionRow[] }>("/mentorship/group-sessions"),
    // M7.7a: refused (403) until the adult declaration is made; the sections then stay hidden.
    adminGet<{ data: ProgrammeCard[] }>("/mentorship/programmes"),
    adminGet<{ data: MyProgrammeApplication[] }>("/mentorship/programme-applications"),
    // M7.9b (T12): open check-ins for the mentee.
    adminGet<{ data: OpenCheckin[] }>("/mentorship/check-ins"),
    // M7.10 (D-205): the mentee dashboard.
    adminGet<{ data: MentorshipDashboardData }>("/mentorship/dashboard"),
  ]);
  const ok =
    requests.status === "ok" && mentorships.status === "ok" && views.status === "ok" && blocks.status === "ok" && topics.status === "ok" && languages.status === "ok" && industries.status === "ok";

  return (
    <>
      <WorkspaceHeading title="Mentorship" intro="Find a mentor who can guide your studies, career or business. YTP mentorship is free, online only and for adults." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {ok ? (
          <div className="space-y-6">
            {checkins.status === "ok" && <CheckinCards initial={checkins.data.data} />}
            {dashboard.status === "ok" && <MentorshipDashboard data={dashboard.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"} />}
            <GroupSessions
              timeZone={zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"}
              initial={groups.status === "ok" ? groups.data.data : []}
            />
            <MenteeMentorship
              requests={requests.data}
              mentorships={mentorships.data.data}
              views={views.data.data}
              blocks={blocks.data.data}
              topics={topics.data.data}
              languages={languages.data.data}
              industries={industries.data.data}
              programmes={
                <>
                  {myProgrammes.status === "ok" && <MyProgrammes initial={myProgrammes.data.data} />}
                  {programmes.status === "ok" && <ProgrammeFinder initial={programmes.data.data} />}
                </>
              }
            />
          </div>
        ) : (
          <FormMessage tone="error">
            {requests.status === "forbidden" ? "Verify your email address to take part in mentorship." : "Mentorship could not be loaded. Please reload the page."}
          </FormMessage>
        )}
      </div>
    </>
  );
}
