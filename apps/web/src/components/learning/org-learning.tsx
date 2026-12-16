"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { ProviderDetailsForm } from "@/components/learning/provider-details-form";
import { ProviderStatusBadge } from "@/components/learning/status-badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api, describeError } from "@/lib/api-client";
import { LEARNING_KEY_HELP, type LearningKey, type LearningMemberKeys, type OrgLearningState } from "@/lib/learning";

/**
 * An organisation's learning (M8.2 §11.2): its provider request and status, and the members' learning
 * permissions. Owners and learning managers act; everyone else reads. First data comes from the server page.
 */
export function OrgLearning({ initial, members, keyLabels }: { initial: OrgLearningState; members: LearningMemberKeys[]; keyLabels: { key: LearningKey; label: string }[] }) {
  const [state, setState] = useState(initial);
  const base = `/employer/organisations/${state.organisation.id}/learning`;
  const canGiveManager = state.you_are_owner;
  const canGiveOthers = state.your_keys.includes("learning.manager");

  return (
    <div className="space-y-6">
      <ProviderSection state={state} base={base} onChange={setState} />
      <Card>
        <CardHeader>
          <CardTitle>
            <h2 className="text-lg font-semibold text-brand-navy">Learning permissions</h2>
          </CardTitle>
          <CardDescription>
            Separate from the owner and recruiter roles and from the mentorship permissions: no member has a learning permission until it is given. Owners give
            Learning manager; learning managers give the others, never to themselves.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <ul className="space-y-4">
            {members.map((m) => (
              <li key={m.member_id}>
                <MemberKeysForm member={m} keyLabels={keyLabels} base={base} canGiveManager={canGiveManager} canGiveOthers={canGiveOthers} />
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>
    </div>
  );
}

function ProviderSection({ state, base, onChange }: { state: OrgLearningState; base: string; onChange: (s: OrgLearningState) => void }) {
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);
  const provider = state.provider;
  const canAsk = !provider || provider.status === "refused" || provider.status === "withdrawn";

  async function withdraw() {
    if (!window.confirm(provider?.status === "requested" ? "Withdraw the request to YTP?" : "Stop being a learning provider? You can ask again later.")) return;
    setPending(true);
    setMessage(null);
    try {
      onChange((await api.post<{ data: OrgLearningState }>(`${base}/provider/withdraw`)).data);
      setMessage({ tone: "success", text: "Withdrawn." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2 className="text-lg font-semibold text-brand-navy">Learning provider</h2>
        </CardTitle>
        <CardDescription>
          Verified organisations can offer free courses in the YTP Learning Centre. YTP approves the organisation first, and reviews every course before it is
          published. Once approved, the courses are written under &ldquo;Open the organisation&apos;s courses&rdquo;.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        {provider && (
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className="font-medium">{provider.public_name}</span>
            <ProviderStatusBadge status={provider.status} />
          </div>
        )}
        {provider?.status === "requested" && <FormMessage tone="info">Your request is waiting for YTP. You will be told when it is decided.</FormMessage>}
        {provider?.reason && (provider.status === "refused" || provider.status === "suspended") && (
          <FormMessage tone="error">
            {provider.status === "refused" ? "YTP did not approve the request" : "YTP suspended this provider"}: {provider.reason}
          </FormMessage>
        )}
        {!state.you_can_manage ? (
          <p className="text-sm text-muted-foreground">Only an owner or a member with the Learning manager permission can change this.</p>
        ) : canAsk ? (
          state.blocked_reason ? (
            <FormMessage tone="info">{state.blocked_reason}</FormMessage>
          ) : (
            <ProviderDetailsForm
              formName="Ask YTP to approve this organisation as a learning provider"
              idPrefix="org-provider"
              initial={{ public_name: provider?.public_name ?? state.organisation.name, about: provider?.about ?? null }}
              submitLabel="Send the request to YTP"
              pendingLabel="Sending…"
              onSave={async (data) => {
                onChange((await api.post<{ data: OrgLearningState }>(`${base}/provider-request`, data)).data);
                // The request form is replaced once the request exists, so the confirmation lives in the section.
                setMessage({ tone: "success", text: "Request sent. YTP will review it." });
                return "Request sent. YTP will review it.";
              }}
            />
          )
        ) : provider && (provider.status === "requested" || provider.status === "approved") ? (
          <>
            <ProviderDetailsForm
              formName="Change the organisation's provider details"
              idPrefix="org-provider"
              initial={provider}
              submitLabel="Save provider details"
              pendingLabel="Saving…"
              onSave={async (data) => {
                onChange((await api.put<{ data: OrgLearningState }>(`${base}/provider`, data)).data);
                setMessage(null);
                return "Provider details saved.";
              }}
            />
            <div className="border-t pt-4">
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={withdraw}>
                {provider.status === "requested" ? "Withdraw the request" : "Stop being a learning provider"}
              </Button>
            </div>
          </>
        ) : null}
      </CardContent>
    </Card>
  );
}

function MemberKeysForm({
  member,
  keyLabels,
  base,
  canGiveManager,
  canGiveOthers,
}: {
  member: LearningMemberKeys;
  keyLabels: { key: LearningKey; label: string }[];
  base: string;
  canGiveManager: boolean;
  canGiveOthers: boolean;
}) {
  const [keys, setKeys] = useState<LearningKey[]>(member.keys);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);
  const canEdit = canGiveManager || canGiveOthers;

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    try {
      setKeys((await api.put<{ data: { keys: LearningKey[] } }>(`${base}/keys/${member.member_id}`, { keys })).data.keys);
      setMessage({ tone: "success", text: "Learning permissions saved." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <form aria-label={`Learning permissions of ${member.name}`} onSubmit={onSubmit} className="space-y-3 rounded-lg border p-4" noValidate>
      <p className="text-sm font-medium">
        {member.name} <span className="font-normal text-muted-foreground">({member.role === "owner" ? "owner" : "recruiter"})</span>
      </p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <fieldset className="space-y-2" disabled={!canEdit}>
        <legend className="sr-only">Learning keys of {member.name}</legend>
        {keyLabels.map(({ key, label }) => (
          <label key={key} className="flex min-h-11 items-start gap-3 text-sm">
            <input type="checkbox" className="mt-0.5 size-5" checked={keys.includes(key)} onChange={() => setKeys((k) => (k.includes(key) ? k.filter((x) => x !== key) : [...k, key]))} />
            <span>
              <span className="font-medium">{label}</span>
              <span className="block text-muted-foreground">{LEARNING_KEY_HELP[key]}</span>
            </span>
          </label>
        ))}
      </fieldset>
      {canEdit && (
        <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : `Save learning permissions of ${member.name}`}
        </Button>
      )}
    </form>
  );
}
