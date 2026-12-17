"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api, describeError } from "@/lib/api-client";
import { API_INVITATIONS, API_MY_COHORTS, cohortDates, formatDate, type CohortInvitation, type LearnerCohort, type MyCohort } from "@/lib/cohorts";

type Note = { tone: "success" | "error" | "info"; text: string } | null;

/** S9: what the learner is told before joining: who runs it, the courses, and what is shared. */
export function CohortSummary({ cohort, headingLevel = 3 }: { cohort: LearnerCohort; headingLevel?: 2 | 3 }) {
  const Heading = headingLevel === 2 ? "h2" : "h3";
  return (
    <div className="space-y-2 text-sm">
      <Heading className="text-base font-semibold text-brand-navy">{cohort.name}</Heading>
      <p className="text-muted-foreground">
        Run by {cohort.organisation} · {cohortDates(cohort)}
        {cohort.sponsor ? ` · Supported by ${cohort.sponsor}` : ""}
      </p>
      {cohort.note && <p className="whitespace-pre-line">{cohort.note}</p>}
      <div>
        <p className="font-medium">Courses</p>
        <ul className="list-disc pl-5">
          {cohort.courses.map((c) => (
            <li key={c.slug}>
              <Link href={`/app/learning/${c.slug}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                {c.title}
              </Link>
            </li>
          ))}
        </ul>
      </div>
      <div className="rounded-md border bg-muted/40 px-3 py-2">
        <p className="font-medium">What is shared</p>
        <ul className="list-disc pl-5">
          {cohort.shared.map((line) => (
            <li key={line}>{line}</li>
          ))}
        </ul>
      </div>
    </div>
  );
}

/** M8.9 (S4, S6, S7, S10): invitations waiting, and the cohorts this person is in. First data from the server page. */
export function LearnerCohorts({ invitations: initialInvitations, cohorts: initialCohorts }: { invitations: CohortInvitation[]; cohorts: MyCohort[] }) {
  const router = useRouter();
  const [invitations, setInvitations] = useState(initialInvitations);
  const [cohorts, setCohorts] = useState(initialCohorts);
  const [note, setNote] = useState<Note>(null);
  const [busy, setBusy] = useState<string | null>(null);

  async function act(id: string, run: () => Promise<void>) {
    setBusy(id);
    setNote(null);
    try {
      await run();
    } catch (e) {
      setNote({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(null);
    }
  }

  if (invitations.length === 0 && cohorts.length === 0 && note === null) return null;

  return (
    <div className="space-y-6">
      {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
      {invitations.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>
              <h2 className="text-lg font-semibold text-brand-navy">Cohort invitations</h2>
            </CardTitle>
            <CardDescription>An organisation has invited you to take some courses with a group. Joining is up to you; no one is told why if you say no.</CardDescription>
          </CardHeader>
          <CardContent>
            <ul className="space-y-6">
              {invitations.map((i) => (
                <li key={i.id} className="space-y-3 rounded-lg border p-4">
                  <CohortSummary cohort={i.cohort} />
                  <p className="text-xs text-muted-foreground">Open until {formatDate(i.expires_at)}.</p>
                  <div className="flex flex-wrap gap-3">
                    <Button
                      type="button"
                      className="min-h-11"
                      disabled={busy !== null}
                      onClick={() =>
                        act(i.id, async () => {
                          const joined = await api.post<{ data: MyCohort }>(`${API_INVITATIONS}/${i.id}/accept`);
                          setInvitations((list) => list.filter((x) => x.id !== i.id));
                          setCohorts((list) => [joined.data, ...list]);
                          setNote({ tone: "success", text: `You joined ${i.cohort.name}. Its courses are in your list below.` });
                          router.refresh();
                        })
                      }
                    >
                      Join the cohort<span className="sr-only">: {i.cohort.name}</span>
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={busy !== null}
                      onClick={() =>
                        act(i.id, async () => {
                          await api.post(`${API_INVITATIONS}/${i.id}/decline`);
                          setInvitations((list) => list.filter((x) => x.id !== i.id));
                          setNote({ tone: "info", text: "Invitation declined." });
                        })
                      }
                    >
                      No thanks<span className="sr-only">: {i.cohort.name}</span>
                    </Button>
                  </div>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
      {cohorts.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>
              <h2 className="text-lg font-semibold text-brand-navy">My cohorts</h2>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="space-y-6">
              {cohorts.map((m) => (
                <li key={m.cohort.id} className="space-y-3 rounded-lg border p-4">
                  <CohortSummary cohort={m.cohort} />
                  <p className="text-xs text-muted-foreground">Joined {formatDate(m.joined_at)}.</p>
                  <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    disabled={busy !== null}
                    onClick={() => {
                      if (!window.confirm("Leave the cohort? Courses it enrolled you in are withdrawn; your progress is kept if you come back.")) return;
                      void act(m.cohort.id, async () => {
                        await api.post(`${API_MY_COHORTS}/${m.cohort.id}/leave`);
                        setCohorts((list) => list.filter((x) => x.cohort.id !== m.cohort.id));
                        setNote({ tone: "info", text: `You left ${m.cohort.name}.` });
                        router.refresh();
                      });
                    }}
                  >
                    Leave the cohort<span className="sr-only">: {m.cohort.name}</span>
                  </Button>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  );
}

/** S5: join by the cohort link, after seeing what is shared. */
export function JoinCohort({ code, cohort, joined }: { code: string; cohort: LearnerCohort; joined: boolean }) {
  const router = useRouter();
  const [note, setNote] = useState<Note>(joined ? { tone: "info", text: "You are already in this cohort." } : null);
  const [done, setDone] = useState(joined);
  const [pending, setPending] = useState(false);

  async function join() {
    setPending(true);
    setNote(null);
    try {
      await api.post(`${API_MY_COHORTS}/join/${code}`);
      setDone(true);
      setNote({ tone: "success", text: "You joined the cohort. Its courses are in My learning." });
      router.refresh();
    } catch (e) {
      setNote({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <Card>
      <CardContent className="space-y-4 pt-6">
        <CohortSummary cohort={cohort} headingLevel={2} />
        {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
        {done ? (
          <Link href="/app/learning/my" className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
            Go to My learning
          </Link>
        ) : (
          <Button type="button" className="min-h-11" disabled={pending} onClick={join}>
            {pending ? "Joining…" : "Join the cohort"}
          </Button>
        )}
      </CardContent>
    </Card>
  );
}
