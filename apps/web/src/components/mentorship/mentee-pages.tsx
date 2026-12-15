import { CalendarIcon, CheckCircle2Icon, InboxIcon, UsersIcon } from "lucide-react";
import { Suspense, type ReactNode } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MenteeHashForward } from "@/components/mentorship/mentee-hash-forward";
import {
  BlockedPeople,
  FindMentors,
  FindOrganisations,
  MenteeGate,
  ModerationNoticesLink,
  MyMentorships,
  MyRequests,
  ProfileViews,
} from "@/components/mentorship/mentee-mentorship";
import { DEFAULT_ZONE } from "@/components/mentorship/mentor-page";
import { MentorshipDashboard } from "@/components/mentorship/mentorship-dashboard";
import { CheckinCards } from "@/components/mentorship/mentorship-monitoring";
import { MyProgrammes, ProgrammeFinder } from "@/components/mentorship/mentorship-programmes";
import { GroupSessions } from "@/components/mentorship/mentorship-tools";
import { StatTile } from "@/components/ui/stat-tile";
import { adminGet, type AdminResult } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type {
  BlockRow,
  MenteeRequestsPayload,
  MentorshipDashboardData,
  MentorshipRow,
  MyProgrammeApplication,
  NamedRef,
  OpenCheckin,
  ProfileView,
  ProgrammeCard,
  SessionRow,
  Topic,
} from "@/lib/mentorship";

/** Where the mentee pages live: the Talent workspace, or the mentorship area every account has (U6a, D-220). */
export type MenteeBase = "/app/talent/mentorship" | "/app/mentorship";

export const MENTEE_PAGES = {
  find: { title: "Find a mentor", intro: "Mentors who chose to be found. Newest profiles first; there is no automatic matching." },
  organisations: {
    title: "Organisations and programmes",
    intro: "Verified organisations that offer mentorship, and the programmes they run. You apply, and an organisation can match you with a mentor.",
  },
  requests: { title: "My requests", intro: "Requests you sent to mentors and organisations, and what happened to them." },
  mentorships: { title: "My mentorships", intro: "Open a mentorship for its agreement, goals, sessions and messages. Group sessions you are invited to are here too." },
  privacy: { title: "Privacy and blocking", intro: "Who opened the profile you shared, people you blocked, and moderation notices." },
} as const;

export type MenteePart = keyof typeof MENTEE_PAGES;

/** One mentee page: the heading, then its own sections, loaded on the server inside Suspense. */
export function MenteePage({ base, part }: { base: MenteeBase; part: MenteePart }) {
  const page = MENTEE_PAGES[part];
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceHeading title={page.title} intro={page.intro} />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <Suspense fallback={<WorkspaceLoading />}>
          <PartLoader base={base} part={part} />
        </Suspense>
      </div>
    </Suspense>
  );
}

/** The Mentorship home: what waits for the person, as counts linking to each page, then the M7.10 dashboard. */
export function MenteeHome({ base }: { base: MenteeBase }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <MenteeHashForward base={base} />
      <WorkspaceHeading title="Mentorship" intro="Find a mentor who can guide your studies, career or business. YTP mentorship is free, online only and for adults." />
      <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
        <Suspense fallback={<WorkspaceLoading />}>
          <HomeLoader base={base} />
        </Suspense>
      </div>
    </Suspense>
  );
}

function LoadError({ result }: { result: AdminResult<unknown> }) {
  return (
    <FormMessage tone="error">
      {result.status === "forbidden" ? "Verify your email address to take part in mentorship." : "Mentorship could not be loaded. Please reload the page."}
    </FormMessage>
  );
}

async function HomeLoader({ base }: { base: MenteeBase }) {
  await requireUser({ next: base });
  const [requests, mentorships, dashboard, checkins, zone] = await Promise.all([
    adminGet<MenteeRequestsPayload>("/mentorship/requests"),
    adminGet<{ data: MentorshipRow[] }>("/mentorship/mentorships"),
    adminGet<{ data: MentorshipDashboardData }>("/mentorship/dashboard"),
    // M7.9b (T12): open check-ins for the mentee.
    adminGet<{ data: OpenCheckin[] }>("/mentorship/check-ins"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);
  if (requests.status !== "ok") return <LoadError result={requests} />;

  const active = mentorships.status === "ok" ? mentorships.data.data.filter((m) => m.status === "active" || m.status === "paused").length : null;
  const board = dashboard.status === "ok" ? dashboard.data.data : null;
  const toConfirm = board ? board.milestones_waiting.length : null;
  const waiting = requests.data.data.filter((r) => r.status === "pending" || r.status === "offered").length;

  return (
    <MenteeGate declared={requests.data.adult_declared}>
      <section aria-label="Your mentoring" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatTile
          href={`${base}/mentorships`}
          label="Active mentorships"
          value={active ?? "—"}
          hint={active ? "Open one to continue" : "Find a mentor to start"}
          icon={<UsersIcon />}
        />
        <StatTile
          href={`${base}/mentorships`}
          label="Upcoming sessions"
          value={board ? board.upcoming.length : "—"}
          hint="In the next 14 days"
          icon={<CalendarIcon />}
        />
        <StatTile
          href={`${base}/mentorships`}
          label="Milestones to confirm"
          value={toConfirm ?? "—"}
          hint={toConfirm ? "Your mentor marked them done" : "Nothing waits for you"}
          icon={<CheckCircle2Icon />}
          attention={!!toConfirm}
        />
        <StatTile
          href={`${base}/requests`}
          label="Requests waiting"
          value={waiting}
          hint={waiting ? "Mentors answer within 7 days" : "None waiting"}
          icon={<InboxIcon />}
        />
      </section>
      {checkins.status === "ok" && <CheckinCards initial={checkins.data.data} />}
      {board && <MentorshipDashboard data={board} timeZone={zone.status === "ok" ? zone.data.data.time_zone : DEFAULT_ZONE} />}
    </MenteeGate>
  );
}

async function PartLoader({ base, part }: { base: MenteeBase; part: MenteePart }) {
  await requireUser({ next: `${base}/${part}` });
  const requests = await adminGet<MenteeRequestsPayload>("/mentorship/requests");
  if (requests.status !== "ok") return <LoadError result={requests} />;
  const body = await partBody(part, requests.data);
  return <MenteeGate declared={requests.data.adult_declared}>{body}</MenteeGate>;
}

async function partBody(part: MenteePart, requests: MenteeRequestsPayload): Promise<ReactNode> {
  switch (part) {
    case "find": {
      const [topics, languages, industries] = await Promise.all([
        adminGet<{ data: Topic[] }>("/mentorship/topics"),
        adminGet<{ data: NamedRef[] }>("/reference/languages"),
        adminGet<{ data: NamedRef[] }>("/reference/industries"),
      ]);
      if (topics.status !== "ok" || languages.status !== "ok" || industries.status !== "ok") return <LoadError result={topics} />;
      return <FindMentors topics={topics.data.data} languages={languages.data.data} industries={industries.data.data} />;
    }
    case "organisations": {
      const [topics, programmes, mine] = await Promise.all([
        adminGet<{ data: Topic[] }>("/mentorship/topics"),
        // M7.7a: refused (403) until the adult declaration is made; the sections then stay hidden.
        adminGet<{ data: ProgrammeCard[] }>("/mentorship/programmes"),
        adminGet<{ data: MyProgrammeApplication[] }>("/mentorship/programme-applications"),
      ]);
      if (topics.status !== "ok") return <LoadError result={topics} />;
      return (
        <>
          <FindOrganisations topics={topics.data.data} />
          {mine.status === "ok" && <MyProgrammes initial={mine.data.data} />}
          {programmes.status === "ok" && <ProgrammeFinder initial={programmes.data.data} />}
        </>
      );
    }
    case "requests":
      return <MyRequests initial={requests} />;
    case "mentorships": {
      const [mentorships, groups, zone] = await Promise.all([
        adminGet<{ data: MentorshipRow[] }>("/mentorship/mentorships"),
        adminGet<{ data: SessionRow[] }>("/mentorship/group-sessions"),
        adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
      ]);
      if (mentorships.status !== "ok") return <LoadError result={mentorships} />;
      return (
        <>
          <MyMentorships initial={mentorships.data.data} />
          <GroupSessions timeZone={zone.status === "ok" ? zone.data.data.time_zone : DEFAULT_ZONE} initial={groups.status === "ok" ? groups.data.data : []} />
        </>
      );
    }
    case "privacy": {
      const [views, blocks] = await Promise.all([
        adminGet<{ data: ProfileView[] }>("/mentorship/profile-views"),
        adminGet<{ data: BlockRow[] }>("/mentorship/blocks"),
      ]);
      if (views.status !== "ok" || blocks.status !== "ok") return <LoadError result={views.status !== "ok" ? views : blocks} />;
      return (
        <>
          <ProfileViews views={views.data.data} />
          <BlockedPeople initial={blocks.data.data} />
          <ModerationNoticesLink />
        </>
      );
    }
  }
}
