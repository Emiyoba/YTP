"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { MenteeDeclaration, Section, useAction } from "@/components/mentorship/mentee-mentorship";
import { ReportButton } from "@/components/mentorship/report-button";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import {
  AVAILABILITY_LABEL,
  EXPERIENCE_LABEL,
  FREQUENCY_LABEL,
  weekdayName,
  type Frequency,
  type MentorDetail,
  type OrgDetail,
  type Topic,
} from "@/lib/mentorship";

const field = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const select = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const MAX_TOPICS = 3;

type Target = { kind: "mentor"; profileId: string; name: string } | { kind: "organisation"; organisationId: string; name: string };

/** The request form (M7.4 §4.5): what the mentee writes, and only what they choose to share (K4). */
function RequestForm({ target, topics, hasTalentProfile, onSent }: { target: Target; topics: Topic[]; hasTalentProfile: boolean; onSent: () => void }) {
  const { result, pending, errors, run } = useAction();
  const [chosen, setChosen] = useState<string[]>([]);

  function toggle(id: string) {
    setChosen((c) => (c.includes(id) ? c.filter((x) => x !== id) : c.length >= MAX_TOPICS ? c : [...c, id]));
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(async () => {
      await api.post("/mentorship/requests", {
        ...(target.kind === "mentor" ? { mentor_profile_id: target.profileId } : { organisation_id: target.organisationId }),
        objectives: form.get("request_objectives"),
        background: form.get("request_background") || null,
        message: form.get("request_message") || null,
        frequency: form.get("request_frequency"),
        duration_months: Number(form.get("request_duration")),
        topics: chosen,
        share_talent_profile: form.get("request_share") === "on",
      });
      onSent();
      return target.kind === "mentor"
        ? `Your request has been sent to ${target.name}. They have 7 days to answer.`
        : `Your request has been sent to ${target.name}. They will offer it to one of their mentors.`;
    });
  }

  return (
    <form aria-label={`Mentorship request to ${target.name}`} onSubmit={onSubmit} className="space-y-4" noValidate>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <div className="space-y-1.5">
        <label htmlFor="request_objectives" className="text-sm font-medium">
          What do you hope to achieve?
        </label>
        <textarea id="request_objectives" name="request_objectives" rows={4} maxLength={1000} className={field} aria-invalid={errors?.field("objectives") ? true : undefined} />
        {errors?.field("objectives") && <p className="text-sm text-destructive">{errors.field("objectives")}</p>}
      </div>
      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">Topics (up to {MAX_TOPICS})</legend>
        <div className="grid gap-1 sm:grid-cols-2">
          {topics.map((t) => (
            <label key={t.id} className="flex min-h-11 items-center gap-3 text-sm">
              <input type="checkbox" className="size-4" checked={chosen.includes(t.id)} onChange={() => toggle(t.id)} />
              {t.name}
            </label>
          ))}
        </div>
        {errors?.field("topics") && <p className="text-sm text-destructive">{errors.field("topics")}</p>}
      </fieldset>
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="space-y-1.5">
          <label htmlFor="request_frequency" className="text-sm font-medium">
            How often would you like to meet online?
          </label>
          <select id="request_frequency" name="request_frequency" className={select} defaultValue="fortnightly">
            {(Object.keys(FREQUENCY_LABEL) as Frequency[]).map((f) => (
              <option key={f} value={f}>
                {FREQUENCY_LABEL[f]}
              </option>
            ))}
          </select>
        </div>
        <div className="space-y-1.5">
          <label htmlFor="request_duration" className="text-sm font-medium">
            For how long?
          </label>
          <select id="request_duration" name="request_duration" className={select} defaultValue="3">
            <option value="1">1 month</option>
            <option value="3">3 months</option>
            <option value="6">6 months</option>
          </select>
        </div>
      </div>
      <div className="space-y-1.5">
        <label htmlFor="request_background" className="text-sm font-medium">
          A little about you (optional)
        </label>
        <textarea id="request_background" name="request_background" rows={3} maxLength={500} className={field} />
      </div>
      <div className="space-y-1.5">
        <label htmlFor="request_message" className="text-sm font-medium">
          Anything else you want to say (optional)
        </label>
        <textarea id="request_message" name="request_message" rows={3} maxLength={1000} className={field} />
        <p className="text-xs text-muted-foreground">Do not include phone numbers or addresses. Mentorship on YTP is online only.</p>
      </div>
      {hasTalentProfile && (
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" name="request_share" className="mt-0.5 size-4" />
          <span>
            Share my YTP profile with this request. {target.kind === "mentor" ? "The mentor" : "The organisation's coordinators and the mentor they offer it to"} will see what employers see
            (never your email address, documents or town) while the request waits and while your mentorship lasts. You can see each time it is opened.
          </span>
        </label>
      )}
      <Button type="submit" className="min-h-11" disabled={pending}>
        {pending ? "Sending…" : "Send request"}
      </Button>
    </form>
  );
}

function BlockButton({ profileId, name, onDone }: { profileId: string; name: string; onDone: () => void }) {
  const { result, pending, run } = useAction();
  return (
    <div className="space-y-2">
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <Button
        type="button"
        variant="outline"
        className="min-h-11"
        disabled={pending}
        onClick={() =>
          void run(async () => {
            await api.post("/mentorship/blocks", { from: "mentor_profile", id: profileId });
            onDone();
            return null;
          })
        }
      >
        Block {name}
      </Button>
      <p className="text-xs text-muted-foreground">They will not be told. You can unblock them from your mentorship page.</p>
    </div>
  );
}

/** A mentor's page for mentees (M7.4 §4.2). */
export function MentorDetailView({ mentor, topics, hasTalentProfile, declared }: { mentor: MentorDetail; topics: Topic[]; hasTalentProfile: boolean; declared: boolean }) {
  const [isDeclared, setDeclared] = useState(declared);
  const [sent, setSent] = useState(Boolean(mentor.your_request));
  const [blocked, setBlocked] = useState(false);
  if (!isDeclared) return <MenteeDeclaration onDone={() => setDeclared(true)} />;
  if (blocked) {
    return (
      <Section id="blocked" title="Blocked">
        <p className="text-sm">
          You have blocked {mentor.display_name}. <Link href="/app/mentorship" className="text-primary underline underline-offset-2">Back to mentorship</Link>
        </p>
      </Section>
    );
  }
  const canAsk = mentor.availability === "accepting" && !sent && !mentor.your_mentor;
  return (
    <div className="space-y-6">
      <Section id="mentor" title={mentor.display_name} description={mentor.headline ?? undefined}>
        <div className="space-y-3 text-sm">
          {mentor.bio && <p className="whitespace-pre-line">{mentor.bio}</p>}
          <dl className="grid gap-2 sm:grid-cols-[10rem_1fr]">
            {mentor.experience_band && (
              <>
                <dt className="font-medium">Experience</dt>
                <dd>{EXPERIENCE_LABEL[mentor.experience_band]}</dd>
              </>
            )}
            <dt className="font-medium">Topics</dt>
            <dd>{mentor.topics.join(", ") || "—"}</dd>
            <dt className="font-medium">Languages</dt>
            <dd>{mentor.languages.join(", ") || "—"}</dd>
            {mentor.industries.length > 0 && (
              <>
                <dt className="font-medium">Industries</dt>
                <dd>{mentor.industries.join(", ")}</dd>
              </>
            )}
            {mentor.skills.length > 0 && (
              <>
                <dt className="font-medium">Skills</dt>
                <dd>{mentor.skills.join(", ")}</dd>
              </>
            )}
            {mentor.available_days.length > 0 && (
              <>
                <dt className="font-medium">Usually available</dt>
                <dd>{mentor.available_days.map(weekdayName).join(", ")}</dd>
              </>
            )}
            {mentor.organisations.length > 0 && (
              <>
                <dt className="font-medium">Mentors with</dt>
                <dd>{mentor.organisations.join(", ")}</dd>
              </>
            )}
            <dt className="font-medium">Requests</dt>
            <dd>{AVAILABILITY_LABEL[mentor.availability]}</dd>
          </dl>
        </div>
      </Section>
      <Section id="ask" title={`Ask ${mentor.display_name} for mentorship`}>
        {mentor.your_mentor ? (
          <p className="text-sm">{mentor.display_name} is already your mentor.</p>
        ) : sent ? (
          <p className="text-sm">
            Your request is waiting for an answer. <Link href="/app/mentorship" className="text-primary underline underline-offset-2">See your requests</Link>
          </p>
        ) : canAsk ? (
          <RequestForm target={{ kind: "mentor", profileId: mentor.id, name: mentor.display_name }} topics={topics} hasTalentProfile={hasTalentProfile} onSent={() => setSent(true)} />
        ) : (
          <p className="text-sm">{mentor.display_name} is not taking requests right now.</p>
        )}
      </Section>
      <BlockButton profileId={mentor.id} name={mentor.display_name} onDone={() => setBlocked(true)} />
      <ReportButton targetType="mentor_profile" targetId={mentor.id} what={`${mentor.display_name}'s profile`} blockName={mentor.display_name} onBlocked={() => setBlocked(true)} />
    </div>
  );
}

/** An organisation's mentorship page for mentees (M7.4 §4.2). */
export function OrgDetailView({ org, topics, hasTalentProfile, declared }: { org: OrgDetail; topics: Topic[]; hasTalentProfile: boolean; declared: boolean }) {
  const [isDeclared, setDeclared] = useState(declared);
  const [sent, setSent] = useState(Boolean(org.your_request));
  if (!isDeclared) return <MenteeDeclaration onDone={() => setDeclared(true)} />;
  return (
    <div className="space-y-6">
      <Section id="org" title={org.name} description={org.mode === "offers" ? "Offers mentorship" : "Supports mentorship"}>
        <div className="space-y-3 text-sm">
          {org.summary && <p className="whitespace-pre-line">{org.summary}</p>}
          {org.how_we_mentor && (
            <>
              <h3 className="font-medium">How we mentor</h3>
              <p className="whitespace-pre-line">{org.how_we_mentor}</p>
            </>
          )}
          <p>
            <span className="font-medium">Topics:</span> {org.topics.join(", ") || "—"}
          </p>
          <p>
            <span className="font-medium">Languages:</span> {org.languages.join(", ") || "—"}
          </p>
          {org.mentors.length > 0 && (
            <>
              <h3 className="font-medium">Mentors</h3>
              <ul className="list-disc pl-5">
                {org.mentors.map((m) => (
                  <li key={m.name}>
                    {m.name}
                    {m.headline ? ` · ${m.headline}` : ""}
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
      </Section>
      {org.mode === "offers" ? (
        <Section id="ask-org" title={`Ask ${org.name} for a mentor`} description="The organisation offers your request to one of its mentors, who decides whether to accept.">
          {sent ? (
            <p className="text-sm">
              Your request is with {org.name}. <Link href="/app/mentorship" className="text-primary underline underline-offset-2">See your requests</Link>
            </p>
          ) : (
            <RequestForm target={{ kind: "organisation", organisationId: org.id, name: org.name }} topics={topics} hasTalentProfile={hasTalentProfile} onSent={() => setSent(true)} />
          )}
        </Section>
      ) : (
        <p className="text-sm">{org.name} supports mentorship but does not take requests.</p>
      )}
    </div>
  );
}
