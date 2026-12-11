"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { MyMentorships, Section, useAction } from "@/components/mentorship/mentee-mentorship";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import { FREQUENCY_LABEL, shortDate, type MentorRequest, type MentorshipRow, type SharedTalentProfile } from "@/lib/mentorship";

const field = "w-full rounded-md border bg-background px-3 py-2 text-sm";

function humanise(key: string): string {
  const text = key.replace(/_/g, " ");
  return text.charAt(0).toUpperCase() + text.slice(1);
}

function itemText(item: Record<string, unknown>): string {
  return Object.entries(item)
    .filter(([k, v]) => k !== "id" && (typeof v === "string" || typeof v === "number") && String(v).trim() !== "")
    .map(([, v]) => String(v))
    .join(" · ");
}

/** A talent profile the mentee chose to share (K4): what employers see, marked as self-declared. */
export function SharedProfile({ profile }: { profile: SharedTalentProfile }) {
  const sections = Object.entries(profile.sections).filter(([, items]) => items.length > 0);
  return (
    <div className="space-y-2 rounded-lg border bg-muted/30 p-4 text-sm">
      <p className="font-medium">{profile.name}&apos;s shared YTP profile</p>
      <p className="text-xs text-muted-foreground">Self-declared by the young person. Opening it is recorded and they can see that you did.</p>
      {profile.headline && <p>{profile.headline}</p>}
      {profile.bio && <p className="whitespace-pre-line">{profile.bio}</p>}
      {profile.career_interests.length > 0 && <p>Career interests: {profile.career_interests.join(", ")}</p>}
      {profile.industries.length > 0 && <p>Industries: {profile.industries.join(", ")}</p>}
      {sections.map(([key, items]) => (
        <div key={key}>
          <p className="font-medium">{humanise(key)}</p>
          <ul className="list-disc pl-5">
            {items.map((item, i) => (
              <li key={i}>{itemText(item)}</li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  );
}

function RequestCard({ request, onChange }: { request: MentorRequest; onChange: () => Promise<void> }) {
  const { result, pending, run } = useAction();
  const [profile, setProfile] = useState<SharedTalentProfile | null>(null);
  const [declining, setDeclining] = useState(false);
  const name = request.mentee ?? "Deleted account";

  function openProfile() {
    void run(async () => {
      const res = await api.get<{ data: MentorRequest & { talent_profile: SharedTalentProfile | null } }>(`/mentorship/requests/${request.id}`);
      setProfile(res.data.talent_profile);
      return res.data.talent_profile ? null : "The profile is no longer shared.";
    });
  }

  function accept() {
    void run(async () => {
      await api.post(`/mentorship/requests/${request.id}/accept`);
      await onChange();
      return null;
    });
  }

  function decline(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const message = String(new FormData(event.currentTarget).get(`decline_${request.id}`) ?? "").trim();
    void run(async () => {
      await api.post(`/mentorship/requests/${request.id}/decline`, { message: message || null });
      await onChange();
      return null;
    });
  }

  function block() {
    void run(async () => {
      await api.post("/mentorship/blocks", { from: "request", id: request.id });
      await onChange();
      return null;
    });
  }

  return (
    <article aria-label={`Request from ${name}`} className="space-y-2 rounded-lg border p-4 text-sm">
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <p>
        <span className="font-medium">{name}</span>
        {request.organisation && <> · offered to you by {request.organisation}</>} · answer by {shortDate(request.expires_at)}
      </p>
      <p className="whitespace-pre-line">{request.objectives}</p>
      <p className="text-muted-foreground">
        {request.topics.join(", ")} · {FREQUENCY_LABEL[request.frequency]} for {request.duration_months} {request.duration_months === 1 ? "month" : "months"}
      </p>
      {request.background && <p>About them: {request.background}</p>}
      {request.message && <p>Message: {request.message}</p>}
      {request.share_talent_profile && !profile && (
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={openProfile}>
          Open {name}&apos;s shared profile
        </Button>
      )}
      {profile && <SharedProfile profile={profile} />}
      {request.can_answer && (
        <div className="flex flex-wrap gap-3 pt-1">
          <Button type="button" className="min-h-11" disabled={pending} onClick={accept}>
            Accept {name}
          </Button>
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setDeclining((d) => !d)} aria-expanded={declining}>
            Decline
          </Button>
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={block}>
            Block {name}
          </Button>
        </div>
      )}
      {declining && (
        <form aria-label={`Decline the request from ${name}`} onSubmit={decline} className="space-y-2" noValidate>
          <label htmlFor={`decline_${request.id}`} className="text-sm font-medium">
            A short message (optional)
          </label>
          <textarea id={`decline_${request.id}`} name={`decline_${request.id}`} rows={2} maxLength={500} className={field} />
          <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
            Send decline
          </Button>
        </form>
      )}
    </article>
  );
}

type Capacity = { used: number; max: number };

/** The mentor's received requests and mentees (M7.4 §4.5, D-156). */
export function MentorRequests({ initial, mentorships, capacity }: { initial: MentorRequest[]; mentorships: MentorshipRow[]; capacity: Capacity }) {
  const [rows, setRows] = useState(initial);
  const [mentees, setMentees] = useState(mentorships);
  const [cap, setCap] = useState(capacity);
  const [key, setKey] = useState(0);

  async function reload() {
    const [received, open] = await Promise.all([
      api.get<{ data: MentorRequest[] }>("/mentorship/requests/received"),
      api.get<{ data: MentorshipRow[]; capacity: Capacity }>("/mentorship/mentorships?as=mentor"),
    ]);
    setRows(received.data);
    setMentees(open.data);
    setCap(open.capacity);
    setKey((k) => k + 1);
  }

  const waiting = rows.filter((r) => r.can_answer);
  return (
    <>
      <Section
        id="requests"
        title="Requests"
        description={`You mentor ${cap.used} of up to ${cap.max} people. Requests expire after 7 days without an answer; the young person is told if you decline.`}
      >
        {waiting.length === 0 ? (
          <p className="text-sm">No requests are waiting for you.</p>
        ) : (
          <ul className="space-y-3">
            {waiting.map((r) => (
              <li key={r.id}>
                <RequestCard request={r} onChange={reload} />
              </li>
            ))}
          </ul>
        )}
      </Section>
      <MyMentorships key={key} initial={mentees} as="mentor" />
    </>
  );
}
