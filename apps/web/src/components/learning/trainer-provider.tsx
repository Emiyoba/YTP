"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { ProviderDetailsForm } from "@/components/learning/provider-details-form";
import { ProviderStatusBadge } from "@/components/learning/status-badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api, describeError } from "@/lib/api-client";
import type { LearningProvider } from "@/lib/learning";

/**
 * A trainer's own provider record (M8.2 §11.2), in the Training Partner workspace. Holding the Training
 * Partner role is enough: the record is approved at once (Z6). First data comes from the server page.
 */
export function TrainerProvider({ initial }: { initial: LearningProvider | null }) {
  const [provider, setProvider] = useState(initial);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);

  async function withdraw() {
    if (!window.confirm("Withdraw your provider record? You can open it again later.")) return;
    setPending(true);
    setMessage(null);
    try {
      setProvider((await api.post<{ data: LearningProvider }>("/learning/provider/withdraw")).data);
      setMessage({ tone: "success", text: "Your provider record is withdrawn." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  const open = provider === null || provider.status === "withdrawn";

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2 className="text-lg font-semibold text-brand-navy">Your provider record</h2>
        </CardTitle>
        <CardDescription>
          As a Training Partner you can offer courses in the YTP Learning Centre. Every course is reviewed by YTP before it is published. Creating courses comes in a
          later update.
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
        {provider?.status === "suspended" && (
          <FormMessage tone="error">
            YTP suspended your provider record{provider.reason ? `: ${provider.reason}` : "."} Contact YTP if you think this is a mistake.
          </FormMessage>
        )}
        {open ? (
          <ProviderDetailsForm
            formName="Create your provider record"
            idPrefix="trainer"
            initial={{ public_name: provider?.public_name ?? "", about: provider?.about ?? null }}
            submitLabel={provider ? "Open my provider record again" : "Create my provider record"}
            pendingLabel="Saving…"
            onSave={async (data) => {
              setProvider((await api.post<{ data: LearningProvider }>("/learning/provider", data)).data);
              // The create form is replaced by the change form, so the confirmation lives here, not in the form.
              setMessage({ tone: "success", text: "Your provider record is active." });
              return "Your provider record is active.";
            }}
          />
        ) : provider.status === "approved" ? (
          <>
            <ProviderDetailsForm
              formName="Change your provider record"
              idPrefix="trainer"
              initial={provider}
              submitLabel="Save provider details"
              pendingLabel="Saving…"
              onSave={async (data) => {
                setProvider((await api.put<{ data: LearningProvider }>("/learning/provider", data)).data);
                setMessage(null);
                return "Provider details saved.";
              }}
            />
            <div className="border-t pt-4">
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={withdraw}>
                Withdraw my provider record
              </Button>
            </div>
          </>
        ) : null}
      </CardContent>
    </Card>
  );
}
