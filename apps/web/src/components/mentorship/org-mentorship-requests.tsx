"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Section, useAction } from "@/components/mentorship/mentee-mentorship";
import { SharedProfile } from "@/components/mentorship/mentor-requests";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import { FREQUENCY_LABEL, REQUEST_STATUS_LABEL, shortDate, type OrgRequest, type OrgRequestDetail } from "@/lib/mentorship";

const field = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const select = "h-11 w-full rounded-md border bg-background px-3 text-sm";

function OrgRequestCard({ base, request, onChange }: { base: string; request: OrgRequest; onChange: () => Promise<void> }) {
  const { result, pending, errors, run } = useAction();
  const [detail, setDetail] = useState<OrgRequestDetail | null>(null);
  const name = request.mentee ?? "Deleted account";

  function open() {
    void run(async () => {
      setDetail((await api.get<{ data: OrgRequestDetail }>(`${base}/${request.id}`)).data);
      return null;
    });
  }

  function offer(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const mentor = String(new FormData(event.currentTarget).get(`offer_${request.id}`) ?? "");
    void run(async () => {
      await api.post(`${base}/${request.id}/offer`, { mentor_profile_id: mentor || null });
      await onChange();
      return null;
    });
  }

  function decline(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const message = String(new FormData(event.currentTarget).get(`org_decline_${request.id}`) ?? "").trim();
    void run(async () => {
      await api.post(`${base}/${request.id}/decline`, { message: message || null });
      await onChange();
      return null;
    });
  }

  return (
    <article aria-label={`Request from ${name}`} className="space-y-2 rounded-lg border p-4 text-sm">
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <p>
        <span className="font-medium">{name}</span> · {request.offered_to ? `Offered to ${request.offered_to}` : REQUEST_STATUS_LABEL[request.status]} · sent{" "}
        {shortDate(request.sent_at)}
      </p>
      <p className="whitespace-pre-line">{request.objectives}</p>
      <p className="text-muted-foreground">
        {request.topics.join(", ")} · {FREQUENCY_LABEL[request.frequency]} for {request.duration_months} {request.duration_months === 1 ? "month" : "months"}
      </p>
      {request.background && <p>About them: {request.background}</p>}
      {request.message && <p>Message: {request.message}</p>}
      {request.can_offer && !detail && (
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={open}>
          Answer {name}&apos;s request
        </Button>
      )}
      {detail && (
        <div className="space-y-4 pt-1">
          {detail.talent_profile && <SharedProfile profile={detail.talent_profile} />}
          {detail.offerable_mentors.length === 0 ? (
            <p>None of your affiliated mentors can take this request now (they may be full, paused or not accepting requests).</p>
          ) : (
            <form aria-label={`Offer the request from ${name}`} onSubmit={offer} className="space-y-2" noValidate>
              <label htmlFor={`offer_${request.id}`} className="text-sm font-medium">
                Offer to one of your mentors
              </label>
              <select id={`offer_${request.id}`} name={`offer_${request.id}`} className={select} defaultValue="">
                <option value="" disabled>
                  Choose a mentor
                </option>
                {detail.offerable_mentors.map((m) => (
                  <option key={m.mentor_profile_id} value={m.mentor_profile_id}>
                    {m.name}
                    {m.headline ? ` · ${m.headline}` : ""}
                  </option>
                ))}
              </select>
              {errors?.field("mentor_profile_id") && <p className="text-sm text-destructive">{errors.field("mentor_profile_id")}</p>}
              <p className="text-xs text-muted-foreground">The mentor has 7 days to answer. If they decline or do not answer, the request comes back to you.</p>
              <Button type="submit" className="min-h-11" disabled={pending}>
                Offer request
              </Button>
            </form>
          )}
          <form aria-label={`Decline the request from ${name}`} onSubmit={decline} className="space-y-2" noValidate>
            <label htmlFor={`org_decline_${request.id}`} className="text-sm font-medium">
              Or decline, with a short message (optional)
            </label>
            <textarea id={`org_decline_${request.id}`} name={`org_decline_${request.id}`} rows={2} maxLength={500} className={field} />
            <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
              Decline request
            </Button>
          </form>
        </div>
      )}
    </article>
  );
}

/** Requests sent to the organisation (M7.4 K2, D-156): a coordinator offers each to one affiliated mentor, or declines it. */
export function OrgMentorshipRequests({ organisationId, initial }: { organisationId: string; initial: OrgRequest[] }) {
  const base = `/employer/organisations/${organisationId}/mentorship/requests`;
  const [rows, setRows] = useState(initial);
  const reload = async () => setRows((await api.get<{ data: OrgRequest[] }>(base)).data);
  const waiting = rows.filter((r) => r.status === "pending" || r.status === "offered");
  const past = rows.filter((r) => !(r.status === "pending" || r.status === "offered"));

  return (
    <Section
      id="org-requests"
      title="Mentorship requests"
      description="Young people asking your organisation for a mentor. Offer each request to one affiliated mentor; requests end 21 days after they were sent."
    >
      {waiting.length === 0 ? (
        <p className="text-sm">No requests are waiting.</p>
      ) : (
        <ul className="space-y-3">
          {waiting.map((r) => (
            <li key={`${r.id}-${r.status}-${r.offered_to ?? ""}`}>
              <OrgRequestCard base={base} request={r} onChange={reload} />
            </li>
          ))}
        </ul>
      )}
      {past.length > 0 && (
        <details className="mt-4 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">Earlier requests</summary>
          <ul className="mt-2 divide-y rounded-lg border">
            {past.map((r) => (
              <li key={r.id} className="px-4 py-2">
                {r.mentee ?? "Deleted account"} · {REQUEST_STATUS_LABEL[r.status]} {shortDate(r.responded_at)}
              </li>
            ))}
          </ul>
        </details>
      )}
    </Section>
  );
}
