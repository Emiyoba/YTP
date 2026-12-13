import Link from "next/link";

import { Badge } from "@/components/ui/badge";
import {
  MENTORSHIP_STATUS_LABEL,
  milestoneProgressLabel,
  plainDate,
  sessionsHeldLabel,
  shortDate,
  zonedTime,
  type DashboardMilestone,
  type MentorshipDashboardData,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";

const link = "inline-flex min-h-11 items-center text-primary underline underline-offset-2";

/**
 * The mentor's and the mentee's dashboard (M7.10, D-205, M7_PLAN §4.16 and §4.17): what waits for the person,
 * upcoming sessions and their agendas, their own action items, overdue milestones, the progress per goal in each
 * open mentorship and, for mentees, newly shared materials. Only the person's own shared work is shown.
 */
export function MentorshipDashboard({ data, timeZone }: { data: MentorshipDashboardData; timeZone: string }) {
  const mentor = data.as === "mentor";
  const empty = data.relationships.length === 0 && data.upcoming.length === 0;

  return (
    <Section
      id={`${data.as}-dashboard`}
      title="At a glance"
      description={mentor ? "Your mentees, what waits for you and what is coming up." : "Your mentorships, what waits for you and what is coming up."}
    >
      {empty ? (
        <p className="text-sm text-muted-foreground">
          {mentor ? "You have no active mentees yet. Requests you accept appear here." : "You have no active mentorships yet. When a mentor accepts your request, your progress appears here."}
        </p>
      ) : (
        <div className="space-y-6 text-sm">
          {mentor && (data.requests_waiting ?? 0) > 0 && (
            <p>
              <Badge variant="secondary">{data.requests_waiting === 1 ? "1 request waits for your answer" : `${data.requests_waiting} requests wait for your answer`}</Badge>
            </p>
          )}

          <Part title="Waiting for you">
            {data.milestones_waiting.length === 0 ? (
              <None>Nothing waits for you.</None>
            ) : (
              <ul className="space-y-2">
                {data.milestones_waiting.map((m) => (
                  <li key={m.id} className="rounded-md border p-3">
                    <p>
                      {mentor ? (
                        <>
                          {m.other} achieved <strong>{m.title}</strong>. Acknowledge it.
                        </>
                      ) : (
                        <>
                          {m.other} marked <strong>{m.title}</strong> as done. Confirm it, or return it with a comment. It counts as achieved only when you confirm it.
                        </>
                      )}
                    </p>
                    <MentorshipLink m={m} label={mentor ? `Acknowledge ${m.title}` : `Confirm or return ${m.title}`} />
                  </li>
                ))}
              </ul>
            )}
          </Part>

          <Part title="Upcoming sessions">
            {data.upcoming.length === 0 ? (
              <None>No sessions in the next 14 days.</None>
            ) : (
              <ul className="space-y-2">
                {data.upcoming.map((s) => (
                  <li key={s.id} className="rounded-md border p-3">
                    <p className="font-medium">{s.title}</p>
                    <p className="text-muted-foreground">
                      {zonedTime(s.starts_at, timeZone)} · {s.duration_minutes} minutes · {s.other ?? (s.kind === "programme" ? "Programme session" : "Group session")}
                      {s.status === "proposed" && " · Proposed, not yet agreed"}
                      {s.status === "reschedule_requested" && " · New time asked for"}
                    </p>
                    <p>
                      {s.agenda_items === 0 ? "No agenda items yet." : `${s.agenda_items} agenda ${s.agenda_items === 1 ? "item" : "items"}.`}
                      {!mentor && s.my_agenda_items === 0 && " Add your questions so your mentor can prepare."}
                    </p>
                    <Link href={`/app/mentorship/sessions/${s.id}`} className={link}>
                      Open the session {s.title}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Part>

          <Part title="Your action items">
            {data.actions.total === 0 ? (
              <None>You have no open action items.</None>
            ) : (
              <>
                <ul className="space-y-2">
                  {data.actions.items.map((a) => (
                    <li key={a.id} className="rounded-md border p-3">
                      <p>
                        <span className="font-medium">{a.title}</span> · with {a.other}
                        {a.due_on && ` · due ${plainDate(a.due_on)}`} {a.overdue && <strong className="text-destructive">Overdue</strong>}
                      </p>
                      <Link href={`/app/mentorship/m/${a.mentorship_id}#actions-heading`} className={link}>
                        Open {a.title}
                      </Link>
                    </li>
                  ))}
                </ul>
                {data.actions.total > data.actions.items.length && (
                  <p className="mt-2 text-muted-foreground">
                    Showing {data.actions.items.length} of {data.actions.total}. Open a mentorship to see the rest.
                  </p>
                )}
              </>
            )}
          </Part>

          {data.milestones_overdue.length > 0 && (
            <Part title="Overdue milestones">
              <ul className="space-y-2">
                {data.milestones_overdue.map((m) => (
                  <li key={m.id} className="rounded-md border p-3">
                    <p>
                      <span className="font-medium">{m.title}</span> · with {m.other}
                      {m.due_on && ` · was due ${plainDate(m.due_on)}`}
                    </p>
                    <MentorshipLink m={m} label={`Open ${m.title}`} />
                  </li>
                ))}
              </ul>
            </Part>
          )}

          <Part title={mentor ? "Your mentees" : "Your mentorships"}>
            {data.relationships.length === 0 ? (
              <None>No active mentorships.</None>
            ) : (
              <ul className="space-y-3">
                {data.relationships.map((r) => (
                  <li key={r.id} className="rounded-md border p-3">
                    <p className="font-medium">
                      {r.other}
                      {r.status === "paused" && (
                        <>
                          {" "}
                          <Badge variant="secondary">{MENTORSHIP_STATUS_LABEL.paused}</Badge>
                        </>
                      )}
                    </p>
                    {r.programme && <p className="text-muted-foreground">Programme: {r.programme}</p>}
                    <p className="text-muted-foreground">
                      {sessionsHeldLabel(r.sessions_held, r.sessions_missed)} · {milestoneProgressLabel(r.milestones.achieved, r.milestones.total)}
                      {r.actions.open > 0 && ` · ${r.actions.open} open action ${r.actions.open === 1 ? "item" : "items"}`}
                      {r.last_activity_at && ` · last activity ${shortDate(r.last_activity_at)}`}
                    </p>
                    {r.goals.length > 0 && (
                      <ul className="mt-2 space-y-2">
                        {r.goals.map((g) => (
                          <li key={g.id}>
                            <p>
                              {g.title}: {milestoneProgressLabel(g.achieved, g.total)}
                            </p>
                            <progress
                              className="h-2 w-full accent-primary"
                              max={Math.max(g.total, 1)}
                              value={g.achieved}
                              aria-label={`${g.title}, with ${r.other}: ${milestoneProgressLabel(g.achieved, g.total)}`}
                            />
                          </li>
                        ))}
                      </ul>
                    )}
                    <Link href={`/app/mentorship/m/${r.id}`} className={link}>
                      Open the mentorship with {r.other}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Part>

          {!mentor && (data.materials ?? []).length > 0 && (
            <Part title="Newly shared with you">
              <ul className="space-y-2">
                {(data.materials ?? []).map((m) => (
                  <li key={m.id} className="rounded-md border p-3">
                    <p>
                      <span className="font-medium">{m.title}</span> · from {m.other} · {shortDate(m.shared_at)}
                    </p>
                    <Link href={`/app/mentorship/m/${m.mentorship_id}#materials-heading`} className={link}>
                      Open {m.title}
                    </Link>
                  </li>
                ))}
              </ul>
            </Part>
          )}
        </div>
      )}
    </Section>
  );
}

function Part({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div>
      <h3 className="mb-2 font-semibold">{title}</h3>
      {children}
    </div>
  );
}

function None({ children }: { children: React.ReactNode }) {
  return <p className="text-muted-foreground">{children}</p>;
}

function MentorshipLink({ m, label }: { m: DashboardMilestone; label: string }) {
  return (
    <Link href={`/app/mentorship/m/${m.mentorship_id}#goals-heading`} className={link}>
      {label}
    </Link>
  );
}
