"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api-client";
import type { VideoHost } from "@/lib/courses";

/** The video host allow-list (M8.3, C5, Z4): staff add hosts and switch them on or off; never deleted. */
export function AdminVideoHosts({ initial }: { initial: VideoHost[] }) {
  const [hosts, setHosts] = useState(initial);
  const add = useCourseAction();
  const toggle = useCourseAction();

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const f = new FormData(form);
    const domains = String(f.get("host-domains") ?? "")
      .split(/[\s,]+/)
      .map((d) => d.trim())
      .filter(Boolean);
    void add.run(async () => {
      const created = (await api.post<{ data: VideoHost }>("/admin/learning/video-hosts", { name: String(f.get("host-name") ?? "").trim(), domains })).data;
      setHosts((all) => [...all, created].sort((a, b) => a.name.localeCompare(b.name)));
      form.reset();
      return `"${created.name}" added.`;
    });
  }

  return (
    <div className="space-y-6">
      {toggle.message && <FormMessage tone={toggle.message.tone}>{toggle.message.text}</FormMessage>}
      <ul aria-label="Video hosts" className="divide-y rounded-xl border bg-card">
        {hosts.map((h) => (
          <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 p-4">
            <div className="min-w-0 text-sm">
              <p className="font-medium">
                {h.name}
                {!h.active && <span className="ml-2 font-normal text-muted-foreground">(switched off: no new video links)</span>}
              </p>
              <p className="break-all text-muted-foreground">{h.domains.join(", ")}</p>
            </div>
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={toggle.pending}
              onClick={() =>
                void toggle.run(async () => {
                  const next = (await api.put<{ data: VideoHost }>(`/admin/learning/video-hosts/${h.id}`, { active: !h.active })).data;
                  setHosts((all) => all.map((x) => (x.id === next.id ? next : x)));
                })
              }
            >
              {h.active ? `Switch off ${h.name}` : `Switch on ${h.name}`}
            </Button>
          </li>
        ))}
      </ul>
      <form aria-label="Add a video host" onSubmit={submit} className="space-y-3 rounded-xl border bg-card p-5" noValidate>
        {add.message && <FormMessage tone={add.message.tone}>{add.message.text}</FormMessage>}
        <div className="space-y-1.5">
          <Label htmlFor="host-name">Site name</Label>
          <input id="host-name" name="host-name" maxLength={60} className="h-11 w-full rounded-md border bg-background px-3 text-sm" />
          {add.errors.name && <p className="text-sm text-destructive">{add.errors.name}</p>}
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="host-domains">Web addresses it uses</Label>
          <input id="host-domains" name="host-domains" className="h-11 w-full rounded-md border bg-background px-3 text-sm" aria-describedby="host-domains-hint" />
          <p id="host-domains-hint" className="text-xs text-muted-foreground">
            For example video.example.org, separated by commas. No https:// and no path. Links open on that site.
          </p>
          {add.errors.domains && <p className="text-sm text-destructive">{add.errors.domains}</p>}
        </div>
        <Button type="submit" className="min-h-11" disabled={add.pending}>
          {add.pending ? "Adding…" : "Add the host"}
        </Button>
      </form>
    </div>
  );
}
