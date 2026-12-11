"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";

import { useWork } from "./mentorship-work";

export type MeetingProviderRow = {
  id: string;
  name: string;
  hosts: string[];
  active: boolean;
};

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const hostsOf = (text: string) =>
  text
    .split(/[\s,]+/)
    .map((h) => h.trim())
    .filter(Boolean);

/** Staff maintain the allowed meeting services (H9, L2, D-161). Host names only: a link's host must be one of them or end with "." and one of them. */
export function MeetingProvidersAdmin({
  initial,
}: {
  initial: MeetingProviderRow[];
}) {
  const [rows, setRows] = useState(initial);
  const { result, pending, errors, run } = useWork();
  const reload = async () =>
    setRows(
      (
        await api.get<{ data: MeetingProviderRow[] }>(
          "/admin/mentorship/meeting-providers",
        )
      ).data,
    );
  function toggle(p: MeetingProviderRow) {
    void run(async () => {
      await api.put(`/admin/mentorship/meeting-providers/${p.id}`, {
        name: p.name,
        hosts: p.hosts,
        active: !p.active,
      });
      await reload();
      return p.active
        ? `${p.name} is switched off for new links.`
        : `${p.name} is switched on.`;
    });
  }
  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    void run(async () => {
      await api.post("/admin/mentorship/meeting-providers", {
        name: data.get("name"),
        hosts: hostsOf(String(data.get("hosts") ?? "")),
        active: true,
      });
      form.reset();
      await reload();
      return "Meeting service added.";
    });
  }
  const hostError = Object.keys(errors?.errors ?? {}).find((k) =>
    k.startsWith("hosts"),
  );
  return (
    <div className="space-y-6">
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <ul
        aria-label="Meeting services"
        className="divide-y rounded-xl border bg-card"
      >
        {rows.map((p) => (
          <li
            key={p.id}
            className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm"
          >
            <div className="min-w-0">
              <p className="font-medium text-brand-navy">{p.name}</p>
              <p className="break-words text-muted-foreground">
                {p.hosts.join(", ")}
              </p>
              <p>{p.active ? "On" : "Off"}</p>
            </div>
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={() => toggle(p)}
            >
              {p.active ? `Switch off ${p.name}` : `Switch on ${p.name}`}
            </Button>
          </li>
        ))}
      </ul>
      <form
        aria-label="Add a meeting service"
        onSubmit={add}
        className="space-y-4 rounded-xl border bg-card p-5"
        noValidate
      >
        <div className="space-y-1">
          <label htmlFor="provider-name" className="text-sm font-medium">
            Service name
          </label>
          <input
            id="provider-name"
            name="name"
            className={input}
            maxLength={60}
          />
          {errors?.field("name") && (
            <p className="text-sm text-destructive">{errors.field("name")}</p>
          )}
        </div>
        <div className="space-y-1">
          <label htmlFor="provider-hosts" className="text-sm font-medium">
            Host names, separated by commas (for example meet.example.com)
          </label>
          <input id="provider-hosts" name="hosts" className={input} />
          {hostError && (
            <p className="text-sm text-destructive">
              {errors?.field(hostError)}
            </p>
          )}
        </div>
        <Button type="submit" className="min-h-11" disabled={pending}>
          Add service
        </Button>
      </form>
    </div>
  );
}
