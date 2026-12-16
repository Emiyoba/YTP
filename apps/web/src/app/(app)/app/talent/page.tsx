import type { Metadata } from "next";
import { BellIcon, BookmarkIcon, CalendarIcon, SendIcon } from "lucide-react";
import Link from "next/link";
import { Suspense } from "react";

import { ComingSoonPanel } from "@/components/app/coming-soon";
import { NotificationsOverview } from "@/components/app/notifications-page";
import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EnrolmentCard } from "@/components/learning/my-learning";
import { ProfileCompletion } from "@/components/talent/profile-completion";
import { RecommendedOpportunities } from "@/components/talent/recommended-opportunities";
import { ReviewIndicator } from "@/components/talent/review-indicator";
import { StatTile } from "@/components/ui/stat-tile";
import { adminGet } from "@/lib/auth/admin-data";
import type { MyApplicationSummary, RecommendationsResponse, SavedOpportunityEntry, UnreadCounts } from "@/lib/auth/types";
import { API_ENROLMENTS, type EnrolmentSummary } from "@/lib/enrolments";
import { zonedTime, type MentorshipDashboardData } from "@/lib/mentorship";
import { getModerationSummary, getTalentProfile } from "@/lib/talent-data";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.talent;

export const metadata: Metadata = { title: content.title };

/** Applications still being decided: what a young person waits on. */
const OPEN_STATUSES: MyApplicationSummary["status"][] = ["submitted", "under_review", "shortlisted"];

/**
 * Talent workspace Overview (D-031; U4, D-211): the person's own activity as real counts, profile
 * completion, notifications and the best recommendations. Only features that are not built yet stay
 * "Coming soon" (Y6).
 */
export default function TalentOverviewPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="talent" path="/app/talent">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <div className="mx-auto w-full max-w-5xl space-y-8 px-4 py-8 sm:px-6">
              <Suspense fallback={null}>
                <OverviewReviews />
              </Suspense>
              <Suspense fallback={<p className="text-sm text-muted-foreground">Loading your activity…</p>}>
                <ActivityTiles />
              </Suspense>
              <div className="grid items-start gap-4 md:grid-cols-2">
                <Suspense fallback={<p className="text-sm text-muted-foreground">Loading profile completion…</p>}>
                  <OverviewCompletion />
                </Suspense>
                {/* Its own cell: the panel spans two columns on overviews that place it directly in their grid. */}
                <div>
                  <Suspense fallback={null}>
                    <NotificationsOverview workspace="talent" />
                  </Suspense>
                </div>
              </div>
              <Suspense fallback={null}>
                <OverviewRecommendations />
              </Suspense>
              <Suspense fallback={null}>
                <OverviewLearning />
              </Suspense>
            </div>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

/** Four counts from the person's own records, each opening where it can be acted on. A count that cannot be read shows "—". */
async function ActivityTiles() {
  const [applications, saved, unread, mentorship, zone] = await Promise.all([
    adminGet<{ data: MyApplicationSummary[] }>("/me/applications"),
    adminGet<{ data: SavedOpportunityEntry[] }>("/me/saved-opportunities"),
    adminGet<{ data: UnreadCounts }>("/me/notifications/unread"),
    adminGet<{ data: MentorshipDashboardData }>("/mentorship/dashboard"),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
  ]);

  const open = applications.status === "ok" ? applications.data.data.filter((a) => OPEN_STATUSES.includes(a.status)) : null;
  const shortlisted = open?.filter((a) => a.status === "shortlisted").length ?? 0;
  const savedCount = saved.status === "ok" ? saved.data.data.length : null;
  const unreadCount = unread.status === "ok" ? (unread.data.data.talent ?? 0) : null;
  const next = mentorship.status === "ok" ? mentorship.data.data.upcoming[0] : undefined;
  const timeZone = zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka";

  return (
    <section aria-label="Your activity" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <StatTile
        href="/app/talent/jobs"
        label="Open applications"
        value={open ? open.length : "—"}
        hint={shortlisted > 0 ? `${shortlisted} shortlisted` : open && open.length > 0 ? "Waiting for a decision" : "None yet"}
        icon={<SendIcon />}
        attention={shortlisted > 0}
      />
      <StatTile
        href="/app/talent/jobs"
        label="Saved opportunities"
        value={savedCount ?? "—"}
        hint={savedCount ? "Ready when you are" : "Save ones you like"}
        icon={<BookmarkIcon />}
      />
      <StatTile
        href={next ? `/app/mentorship/sessions/${next.id}` : "/app/talent/mentorship"}
        label="Next mentorship session"
        value={<span className="text-base">{next ? zonedTime(next.starts_at, timeZone) : "None soon"}</span>}
        hint={next ? next.title : "Nothing in the next 14 days"}
        icon={<CalendarIcon />}
      />
      <StatTile
        href="/app/talent/notifications"
        label="Unread notifications"
        value={unreadCount ?? "—"}
        hint={unreadCount ? "See what is new" : "You are up to date"}
        icon={<BellIcon />}
        attention={!!unreadCount}
      />
    </section>
  );
}

/** M8.6 (A13): up to three courses in progress, or an invitation to browse. */
async function OverviewLearning() {
  const result = await adminGet<{ data: EnrolmentSummary[] }>(API_ENROLMENTS);
  const active = result.status === "ok" ? result.data.data.filter((e) => e.status === "active" && e.access !== "left") : [];
  return (
    <section aria-labelledby="overview-learning" className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id="overview-learning" className="font-semibold text-brand-navy">
        Learning Centre
      </h2>
      {active.length === 0 ? (
        <p className="text-sm text-muted-foreground">Free courses from approved providers. Enrol in one and it shows here.</p>
      ) : (
        <ul className="space-y-3">
          {active.slice(0, 3).map((e) => (
            <EnrolmentCard key={e.id} enrolment={e} />
          ))}
        </ul>
      )}
      <p className="flex flex-wrap gap-x-4 text-sm">
        <Link href="/app/learning" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Browse courses
        </Link>
        {active.length > 0 && (
          <Link href="/app/learning/my" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            All my learning
          </Link>
        )}
      </p>
    </section>
  );
}

/** The best few matches from the person's Talent Profile (M3.10.3); the full list is in Jobs & Internships. */
async function OverviewRecommendations() {
  const result = await adminGet<RecommendationsResponse>("/me/recommendations");
  if (result.status !== "ok") return null;
  return <RecommendedOpportunities result={result.data} limit={2} moreHref="/app/talent/jobs" />;
}

/** Unread review updates (D-082 item 3): shown only when at least one is unread; nothing if the count cannot be read. */
async function OverviewReviews() {
  const summary = await getModerationSummary();
  return summary.status === "ok" ? <ReviewIndicator unseen={summary.data.data.unseen} /> : null;
}

/** Live completion panel (D-046): currently available sections only, not a rating. */
async function OverviewCompletion() {
  const result = await getTalentProfile();
  if (result.status !== "ok") {
    return <ComingSoonPanel title="Profile completion">Your profile completion could not be loaded right now.</ComingSoonPanel>;
  }
  return <ProfileCompletion completeness={result.data.completeness} />;
}
