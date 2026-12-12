"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import {
  EVIDENCE_MAX,
  FILE_STATUS_LABEL,
  USAGE_LABEL,
  fileSize,
  materialProgressLabel,
  shortDate,
  type LibraryMeta,
  type LibraryOptions,
  type Material,
  type MaterialUsage,
  type MentorshipWork,
  type MilestoneView,
  type Topic,
} from "@/lib/mentorship";
import { uploadFile } from "@/lib/upload";

import { Section } from "./mentee-mentorship";
import { ReportButton } from "./report-button";
import { useWork } from "./mentorship-work";

/*
 * M7.6a "Personal library" (M7_6_PLAN §4.2, §4.6, D-170): the mentor's library, materials shared into a
 * mentorship, and milestone evidence. M7.6b: the same library, kept by an organisation's content managers
 * (no sharing and no mentee progress there). First data always comes from the server page (D-166).
 */

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const ACCEPT = ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png";

type Opened = { data: { url: string; expires_at: string | null } };
type WorkPayload = { data: MentorshipWork; online_only_warning?: string | null };
type MaterialPayload = { data: Material; online_only_warning?: string | null };

/** A file downloads in place (a signed 5-minute link); a web link opens in a new tab. */
export type Opener = (url: string, kind: "file" | "link") => void;
const defaultOpen: Opener = (url, kind) => {
  if (kind === "link") window.open(url, "_blank", "noopener,noreferrer");
  else window.location.assign(url);
};

function Notice({ result, warning }: { result: { tone: "success" | "error"; text: string } | null; warning?: string | null }) {
  return (
    <>
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {warning && (
        <div className="mb-4">
          <FormMessage tone="error">{warning}</FormMessage>
        </div>
      )}
    </>
  );
}

/* The mentor's library ---------------------------------------------------------------------------- */

export function MentorLibrary({
  initial,
  meta,
  topics,
  open = defaultOpen,
  base = "/mentorship/library",
  organisation = null,
}: {
  initial: Material[];
  meta: LibraryMeta;
  topics: Topic[];
  open?: Opener;
  /** M7.6b: an organisation's library under the Employer workspace. */
  base?: string;
  /** M7.6b: the organisation's name when a content manager keeps its library. */
  organisation?: string | null;
}) {
  const [items, setItems] = useState(initial);
  const [warning, setWarning] = useState<string | null>(null);
  const [kind, setKind] = useState<"file" | "link">("file");
  const [usage, setUsage] = useState<MaterialUsage>("own");
  const { result, pending, run } = useWork();
  const replaceItem = (m: Material) => setItems((rows) => rows.map((r) => (r.id === m.id ? m : r)));

  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const fields: Record<string, string> = {
      kind,
      title: String(data.get("title") ?? ""),
      description: String(data.get("description") ?? ""),
      topic_id: String(data.get("topic_id") ?? ""),
      usage,
      licence: usage === "open_licence" ? String(data.get("licence") ?? "") : "",
    };
    const extra = Object.fromEntries(Object.entries(fields).filter(([, v]) => v !== ""));
    const file = data.get("file");
    void run(async () => {
      const res =
        kind === "file"
          ? await uploadFile<MaterialPayload>(base, file instanceof File ? file : new File([], ""), { extra })
          : await api.post<MaterialPayload>(base, { ...extra, url: String(data.get("url") ?? "") });
      setItems((rows) => [res.data, ...rows]);
      setWarning(res.online_only_warning ?? null);
      form.reset();
      setUsage("own");
      if (kind !== "file") return "Link added.";
      return organisation
        ? "Added. The file is being checked for security; affiliated mentors can share it once it is ready."
        : "Added. The file is being checked for security; you can share it once it is ready.";
    });
  }

  return (
    <Section
      id="library"
      title={organisation ? "Organisation library" : "My library"}
      description={
        organisation
          ? `Files and links that mentors affiliated with ${organisation} can share in mentorships that came through it. ${organisation} owns what is added here.`
          : "Files and links you can share with your own mentees. You keep ownership of what you add."
      }
    >
      <Notice result={result} warning={warning} />
      <p className="mb-4 text-sm text-muted-foreground">
        {items.length} of {meta.max_items} items · {fileSize(meta.quota.used_bytes)} of {fileSize(meta.quota.limit_bytes)} of{" "}
        {organisation ? "the organisation's library storage" : "your document storage"} used
      </p>
      {items.length === 0 ? (
        <p className="text-sm">{organisation ? "The organisation's library is empty." : "Your library is empty."}</p>
      ) : (
        <ul className="space-y-3">
          {items.map((m) => (
            <li key={m.id}>
              <LibraryItem
                material={m}
                meta={meta}
                onChange={replaceItem}
                onDelete={(id) => setItems((rows) => rows.filter((r) => r.id !== id))}
                open={open}
                base={`${base}/${m.id}`}
                organisation={organisation !== null}
              />
            </li>
          ))}
        </ul>
      )}

      <form aria-label={organisation ? "Add to the organisation's library" : "Add to your library"} className="mt-6 space-y-3 border-t pt-5" onSubmit={add}>
        <h3 className="font-medium">{organisation ? "Add an item" : "Add to your library"}</h3>
        <fieldset className="flex flex-wrap gap-4 text-sm">
          <legend className="sr-only">What to add</legend>
          {(["file", "link"] as const).map((k) => (
            <label key={k} className="flex min-h-11 items-center gap-2">
              <input type="radio" name="kind" className="size-5" checked={kind === k} onChange={() => setKind(k)} />
              {k === "file" ? "A file (PDF, JPG or PNG, up to 5 MB)" : "A web link"}
            </label>
          ))}
        </fieldset>
        {kind === "file" ? (
          <div>
            <label htmlFor="library-file" className="mb-1 block text-sm">File</label>
            <input id="library-file" name="file" type="file" accept={ACCEPT} required className="block min-h-11 text-sm" />
          </div>
        ) : (
          <div>
            <label htmlFor="library-url" className="mb-1 block text-sm">Link (starting with https://)</label>
            <input id="library-url" name="url" type="url" required maxLength={500} className={input} placeholder="https://" />
          </div>
        )}
        <div>
          <label htmlFor="library-title" className="mb-1 block text-sm">Title</label>
          <input id="library-title" name="title" required minLength={2} maxLength={150} className={input} />
        </div>
        <div>
          <label htmlFor="library-description" className="mb-1 block text-sm">Description (optional)</label>
          <textarea id="library-description" name="description" maxLength={1000} rows={2} className={area} />
        </div>
        <div>
          <label htmlFor="library-topic" className="mb-1 block text-sm">Topic (optional)</label>
          <select id="library-topic" name="topic_id" className={input} defaultValue="">
            <option value="">No topic</option>
            {topics.map((t) => (
              <option key={t.id} value={t.id}>{t.name}</option>
            ))}
          </select>
        </div>
        <UsageFields idPrefix="library" usage={usage} onUsage={setUsage} />
        <Button type="submit" className="min-h-11" disabled={pending}>Add to library</Button>
      </form>
    </Section>
  );
}

function UsageFields({ idPrefix, usage, onUsage, licence }: { idPrefix: string; usage: MaterialUsage; onUsage: (u: MaterialUsage) => void; licence?: string | null }) {
  return (
    <>
      <fieldset className="space-y-1 text-sm">
        <legend className="mb-1">You may share this because</legend>
        {(Object.keys(USAGE_LABEL) as MaterialUsage[]).map((u) => (
          <label key={u} className="flex min-h-11 items-center gap-2">
            <input type="radio" name={`${idPrefix}-usage`} className="size-5" checked={usage === u} onChange={() => onUsage(u)} />
            {USAGE_LABEL[u]}
          </label>
        ))}
      </fieldset>
      {usage === "open_licence" && (
        <div>
          <label htmlFor={`${idPrefix}-licence`} className="mb-1 block text-sm">Licence (for example CC BY 4.0)</label>
          <input id={`${idPrefix}-licence`} name="licence" required maxLength={100} className={input} defaultValue={licence ?? ""} />
        </div>
      )}
    </>
  );
}

function LibraryItem({
  material: m,
  meta,
  onChange,
  onDelete,
  open,
  base,
  organisation,
}: {
  material: Material;
  meta: LibraryMeta;
  onChange: (m: Material) => void;
  onDelete: (id: string) => void;
  open: Opener;
  base: string;
  organisation: boolean;
}) {
  const [expanded, setExpanded] = useState(false);
  const [detail, setDetail] = useState<Material | null>(null);
  const [mode, setMode] = useState<"none" | "edit" | "replace" | "share">("none");
  const [usage, setUsage] = useState<MaterialUsage>(m.usage);
  const [warning, setWarning] = useState<string | null>(null);
  const { result, pending, run } = useWork();
  const shown = detail ?? m;
  const applied = (res: MaterialPayload, text: string) => {
    onChange(res.data);
    setDetail(res.data);
    setWarning(res.online_only_warning ?? null);
    setMode("none");
    return text;
  };

  // Details (versions and shares) are loaded when the mentor opens them: a click, never the page load.
  function toggle() {
    if (expanded) return setExpanded(false);
    void run(async () => {
      setDetail((await api.get<MaterialPayload>(base)).data);
      setExpanded(true);
      return null;
    });
  }
  function openVersion(version?: number) {
    void run(async () => {
      const res = await api.post<Opened>(`${base}/download`, version ? { version } : {});
      open(res.data.url, res.data.expires_at === null ? "link" : "file");
      return null;
    });
  }
  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    void run(async () =>
      applied(
        await api.put<MaterialPayload>(base, {
          title: String(data.get("title") ?? ""),
          description: String(data.get("description") ?? "") || null,
          topic_id: m.topic_id,
          usage,
          licence: usage === "open_licence" ? String(data.get("licence") ?? "") : null,
        }),
        "Saved.",
      ),
    );
  }
  function replace(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const note = String(data.get("note") ?? "");
    const file = data.get("file");
    void run(async () =>
      applied(
        m.kind === "file"
          ? await uploadFile<MaterialPayload>(`${base}/versions`, file instanceof File ? file : new File([], ""), { extra: note ? { note } : {} })
          : await api.post<MaterialPayload>(`${base}/versions`, { url: String(data.get("url") ?? ""), note: note || null }),
        "New version saved. Your mentees now see this version.",
      ),
    );
  }
  function share(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const ids = new FormData(event.currentTarget).getAll("mentorship_ids").map(String);
    void run(async () => applied(await api.post<MaterialPayload>(`${base}/shares`, { mentorship_ids: ids }), "Shared. Your mentee has been told by email."));
  }
  function withdraw(shareId: string) {
    void run(async () => {
      await api.delete(`/mentorship/material-shares/${shareId}`);
      const fresh = (await api.get<MaterialPayload>(base)).data;
      onChange(fresh);
      setDetail(fresh);
      return "Share withdrawn. Your mentee can no longer open it.";
    });
  }
  function setArchived(archived: boolean) {
    void run(async () => applied(await api.post<MaterialPayload>(`${base}/${archived ? "archive" : "restore"}`), archived ? "Archived." : "Restored."));
  }
  function remove() {
    void run(async () => {
      await api.delete(base);
      onDelete(m.id);
      return null;
    });
  }

  const sharedWith = new Set((shown.shares ?? []).map((s) => s.mentorship_id));
  const shareable = meta.mentorships.filter((x) => !sharedWith.has(x.id));

  return (
    <div className="rounded-md border p-3 text-sm">
      <p className="break-words">
        <span className="font-medium">{m.title}</span> · {m.kind === "file" ? "File" : "Link"} · version {m.version}
        {m.status === "archived" && " · Archived"}
      </p>
      <p className="text-muted-foreground">
        {m.file ? `${m.file.name ?? "File"} · ${fileSize(m.file.size_bytes)} · ${FILE_STATUS_LABEL[m.file.status]}` : m.url}
        {m.topic && ` · ${m.topic}`} · {USAGE_LABEL[m.usage]}
        {m.licence && ` (${m.licence})`}
        {m.open_shares !== null && ` · shared with ${m.open_shares} ${m.open_shares === 1 ? "mentee" : "mentees"}`}
        {organisation && ` · added by ${m.added_by ?? "a former member"}`}
      </p>
      {m.description && <p className="mt-1 break-words">{m.description}</p>}
      {m.hidden && (
        <p className="mt-1 break-words font-medium">
          Hidden by YTP: only you can open it, and it cannot be shared. Reason: {m.hidden_reason}. You can ask for a review in{" "}
          <Link href="/app/mentorship/moderation" className="underline">
            Moderation notices
          </Link>
          .
        </p>
      )}
      <div className="mt-2">
        <Notice result={result} warning={warning} />
      </div>
      <div className="flex flex-wrap gap-2">
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={toggle} aria-expanded={expanded}>
          {expanded ? "Hide details" : "Details"}: {m.title}
        </Button>
        {(m.kind === "link" || m.file?.status === "clean") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openVersion()}>
            Open: {m.title}
          </Button>
        )}
        {m.can.includes("share") && shareable.length > 0 && (
          <Button type="button" className="min-h-11" disabled={pending} onClick={() => setMode(mode === "share" ? "none" : "share")}>
            Share: {m.title}
          </Button>
        )}
        {m.can.includes("replace") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setMode(mode === "replace" ? "none" : "replace")}>
            Replace: {m.title}
          </Button>
        )}
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setMode(mode === "edit" ? "none" : "edit")}>
          Edit: {m.title}
        </Button>
        {m.can.includes("archive") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setArchived(true)}>
            Archive: {m.title}
          </Button>
        )}
        {m.can.includes("restore") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setArchived(false)}>
            Restore: {m.title}
          </Button>
        )}
        {m.can.includes("delete") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={remove}>
            Delete: {m.title}
          </Button>
        )}
      </div>

      {mode === "share" && (
        <form aria-label={`Share ${m.title}`} className="mt-3 space-y-2" onSubmit={share}>
          <fieldset>
            <legend className="mb-1">Share with (your active or paused mentorships)</legend>
            {shareable.map((x) => (
              <label key={x.id} className="flex min-h-11 items-center gap-2">
                <input type="checkbox" name="mentorship_ids" value={x.id} className="size-5" />
                {x.mentee_name ?? "Mentee"}
                {x.status === "paused" && " (paused)"}
              </label>
            ))}
          </fieldset>
          <Button type="submit" className="min-h-11" disabled={pending}>Share now</Button>
        </form>
      )}
      {mode === "replace" && (
        <form aria-label={`Replace ${m.title}`} className="mt-3 space-y-2" onSubmit={replace}>
          {m.kind === "file" ? (
            <div>
              <label htmlFor={`replace-file-${m.id}`} className="mb-1 block">New file</label>
              <input id={`replace-file-${m.id}`} name="file" type="file" accept={ACCEPT} required className="block min-h-11" />
            </div>
          ) : (
            <div>
              <label htmlFor={`replace-url-${m.id}`} className="mb-1 block">New link</label>
              <input id={`replace-url-${m.id}`} name="url" type="url" required maxLength={500} className={input} />
            </div>
          )}
          <div>
            <label htmlFor={`replace-note-${m.id}`} className="mb-1 block">What changed (optional)</label>
            <input id={`replace-note-${m.id}`} name="note" maxLength={300} className={input} />
          </div>
          <Button type="submit" className="min-h-11" disabled={pending}>Save new version</Button>
        </form>
      )}
      {mode === "edit" && (
        <form aria-label={`Edit ${m.title}`} className="mt-3 space-y-2" onSubmit={save}>
          <div>
            <label htmlFor={`edit-title-${m.id}`} className="mb-1 block">Title</label>
            <input id={`edit-title-${m.id}`} name="title" required minLength={2} maxLength={150} defaultValue={m.title} className={input} />
          </div>
          <div>
            <label htmlFor={`edit-description-${m.id}`} className="mb-1 block">Description</label>
            <textarea id={`edit-description-${m.id}`} name="description" maxLength={1000} rows={2} defaultValue={m.description ?? ""} className={area} />
          </div>
          <UsageFields idPrefix={`edit-${m.id}`} usage={usage} onUsage={setUsage} licence={m.licence} />
          <Button type="submit" className="min-h-11" disabled={pending}>Save details</Button>
        </form>
      )}

      {expanded && detail && (
        <div className="mt-3 space-y-3 border-t pt-3">
          {!organisation && (
          <div>
            <h4 className="font-medium">Shared with</h4>
            {(detail.shares ?? []).length === 0 ? (
              <p>Not shared at the moment.</p>
            ) : (
              <ul>
                {(detail.shares ?? []).map((s) => (
                  <li key={s.id} className="flex flex-wrap items-center gap-2">
                    <span>
                      {s.mentee_name ?? "Mentee"} · shared {shortDate(s.shared_at)} · {materialProgressLabel(s)}
                    </span>
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => withdraw(s.id)}>
                      Withdraw from {s.mentee_name ?? "mentee"}
                    </Button>
                  </li>
                ))}
              </ul>
            )}
          </div>
          )}
          <div>
            <h4 className="font-medium">Versions</h4>
            <ul>
              {(detail.versions ?? []).map((v) => (
                <li key={v.version} className="flex flex-wrap items-center gap-2">
                  <span>
                    Version {v.version}
                    {v.created_at && ` · ${shortDate(v.created_at)}`}
                    {v.file && ` · ${v.file.name ?? "File"} · ${FILE_STATUS_LABEL[v.file.status]}`}
                    {v.note && ` · ${v.note}`}
                  </span>
                  {(v.kind === "link" || v.file?.status === "clean") && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openVersion(v.version)}>
                      Open version {v.version}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          </div>
        </div>
      )}
    </div>
  );
}

/* Materials on the mentorship page ---------------------------------------------------------------- */

export function SharedMaterials({
  m,
  onChange,
  library = null,
  open = defaultOpen,
}: {
  m: MentorshipWork;
  onChange: (p: WorkPayload) => void;
  /** What the mentor may still share here, loaded by the server page: their own items and, for a mentorship
   *  that came through an organisation they are affiliated with, the organisation's (M7.6b, N9). */
  library?: LibraryOptions["materials"] | null;
  open?: Opener;
}) {
  const { result, pending, run } = useWork();
  const isMentor = m.role === "mentor";
  const [shareable, setShareable] = useState(library ?? []);

  function shareFromLibrary(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const material = String(new FormData(event.currentTarget).get("material") ?? "");
    void run(async () => {
      await api.post(`/mentorship/library/${material}/shares`, { mentorship_ids: [m.id] });
      setShareable((rows) => rows.filter((x) => x.id !== material));
      onChange(await api.get<WorkPayload>(`/mentorship/mentorships/${m.id}`));
      return "Shared. Your mentee has been told by email.";
    });
  }

  function openShare(id: string, kind: "file" | "link" | null) {
    void run(async () => {
      const res = await api.post<Opened>(`/mentorship/material-shares/${id}/download`);
      open(res.data.url, kind ?? "file");
      // The first opening is recorded; refresh what is shown.
      if (!isMentor) onChange(await api.get<WorkPayload>(`/mentorship/mentorships/${m.id}`));
      return null;
    });
  }
  function mark(id: string, done: boolean) {
    void run(async () => {
      onChange(await api.post<WorkPayload>(`/mentorship/material-shares/${id}/${done ? "done" : "undone"}`));
      return done ? "Marked done." : "Marked not done yet.";
    });
  }
  function withdraw(id: string) {
    void run(async () => {
      onChange(await api.delete<WorkPayload>(`/mentorship/material-shares/${id}`));
      return "Share withdrawn.";
    });
  }

  return (
    <Section
      id="materials"
      title="Materials"
      description={
        isMentor
          ? "What you shared from your library, with when your mentee opened and completed it."
          : "What your mentor shared with you. Your mentor can see when you open and complete materials."
      }
    >
      <Notice result={result} />
      {m.materials.length === 0 ? (
        <p className="text-sm">Nothing has been shared yet.</p>
      ) : (
        <ul className="space-y-3">
          {m.materials.map((s) => (
            <li key={s.id} className="rounded-md border p-3 text-sm">
              <p className="break-words">
                <span className="font-medium">{s.title}</span>
                {s.available ? (
                  <>
                    {" "}· {s.kind === "link" ? "Link" : "File"}
                    {s.from_organisation && " · from the organisation"}
                    {s.from_programme && " · from the programme"}
                    {s.updated_at && ` · version of ${shortDate(s.updated_at)}`}
                  </>
                ) : (
                  " · No longer available"
                )}
              </p>
              {s.description && <p className="break-words text-muted-foreground">{s.description}</p>}
              <p className="text-muted-foreground">
                Shared {shortDate(s.shared_at)} · {materialProgressLabel(s)}
              </p>
              {s.can.length > 0 && (
                <div className="mt-2 flex flex-wrap gap-2">
                  {s.can.includes("open") && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openShare(s.id, s.kind)}>
                      Open: {s.title}
                    </Button>
                  )}
                  {s.can.includes("done") && (
                    <Button type="button" className="min-h-11" disabled={pending} onClick={() => mark(s.id, true)}>
                      Mark done: {s.title}
                    </Button>
                  )}
                  {s.can.includes("undone") && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => mark(s.id, false)}>
                      Not done yet: {s.title}
                    </Button>
                  )}
                  {s.can.includes("withdraw") && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => withdraw(s.id)}>
                      Withdraw: {s.title}
                    </Button>
                  )}
                </div>
              )}
              {!isMentor && s.available && s.material_id && (
                <div className="mt-2">
                  <ReportButton targetType="material" targetId={s.material_id} what={`the item ${s.title}`} />
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {isMentor && m.status !== "completed" && m.status !== "cancelled" && library !== null && (
        <form aria-label="Share from my library" className="mt-4 space-y-2 border-t pt-4 text-sm" onSubmit={shareFromLibrary}>
          {shareable.length === 0 ? (
            <p>Nothing else is ready to share. Add files and links under My library in your mentor workspace.</p>
          ) : (
            <>
              <label htmlFor={`share-material-${m.id}`} className="block">Item to share</label>
              <select id={`share-material-${m.id}`} name="material" required className={input} defaultValue="">
                <option value="" disabled>Choose an item</option>
                {shareable.map((x) => (
                  <option key={x.id} value={x.id}>
                    {x.title}
                    {x.from_organisation ? " (organisation)" : ""}
                  </option>
                ))}
              </select>
              <Button type="submit" className="min-h-11" disabled={pending}>Share with {m.other}</Button>
            </>
          )}
        </form>
      )}
    </Section>
  );
}

/* Milestone evidence ------------------------------------------------------------------------------ */

export function MilestoneEvidence({
  ms,
  onChange,
  open = defaultOpen,
}: {
  ms: MilestoneView;
  onChange: (p: WorkPayload) => void;
  open?: Opener;
}) {
  const [adding, setAdding] = useState(false);
  const [kind, setKind] = useState<"file" | "link">("file");
  const [warning, setWarning] = useState<string | null>(null);
  const { result, pending, run } = useWork();
  const base = `/mentorship/milestones/${ms.id}/evidence`;

  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const label = String(data.get("label") ?? "");
    const file = data.get("file");
    void run(async () => {
      const res =
        kind === "file"
          ? await uploadFile<WorkPayload>(base, file instanceof File ? file : new File([], ""), { extra: { label } })
          : await api.post<WorkPayload>(base, { label, url: String(data.get("url") ?? "") });
      onChange(res);
      setWarning(res.online_only_warning ?? null);
      setAdding(false);
      return "Evidence added.";
    });
  }
  function openItem(id: string, itemKind: "file" | "link") {
    void run(async () => {
      const res = await api.post<Opened>(`${base}/${id}/download`);
      open(res.data.url, itemKind);
      return null;
    });
  }
  function remove(id: string) {
    void run(async () => {
      onChange(await api.delete<WorkPayload>(`${base}/${id}`));
      return "Evidence removed.";
    });
  }

  if (ms.evidence.length === 0 && !ms.can_add_evidence) return null;
  return (
    <div className="space-y-2 border-t pt-2">
      <p className="font-medium">Evidence ({ms.evidence.length} of {EVIDENCE_MAX})</p>
      <Notice result={result} warning={warning} />
      {ms.evidence.length > 0 && (
        <ul className="space-y-1">
          {ms.evidence.map((e) => (
            <li key={e.id} className="flex flex-wrap items-center gap-2">
              <span className="break-words">
                {e.label} · {e.kind === "link" ? "Link" : "File"} · added by the {e.added_by}
                {e.file_status && e.file_status !== "clean" && ` · ${FILE_STATUS_LABEL[e.file_status]}`}
              </span>
              {e.can.includes("open") && (e.kind === "link" || e.file_status === "clean") && (
                <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openItem(e.id, e.kind)}>
                  Open evidence: {e.label}
                </Button>
              )}
              {e.can.includes("remove") && (
                <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => remove(e.id)}>
                  Remove evidence: {e.label}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {ms.can_add_evidence &&
        (adding ? (
          <form aria-label={`Add evidence to ${ms.title}`} className="space-y-2" onSubmit={add}>
            <fieldset className="flex flex-wrap gap-4">
              <legend className="sr-only">Evidence type</legend>
              {(["file", "link"] as const).map((k) => (
                <label key={k} className="flex min-h-11 items-center gap-2">
                  <input type="radio" name={`evidence-kind-${ms.id}`} className="size-5" checked={kind === k} onChange={() => setKind(k)} />
                  {k === "file" ? "A file (PDF, JPG or PNG)" : "A web link"}
                </label>
              ))}
            </fieldset>
            <div>
              <label htmlFor={`evidence-label-${ms.id}`} className="mb-1 block">Label</label>
              <input id={`evidence-label-${ms.id}`} name="label" required minLength={2} maxLength={150} className={input} />
            </div>
            {kind === "file" ? (
              <div>
                <label htmlFor={`evidence-file-${ms.id}`} className="mb-1 block">File</label>
                <input id={`evidence-file-${ms.id}`} name="file" type="file" accept={ACCEPT} required className="block min-h-11" />
              </div>
            ) : (
              <div>
                <label htmlFor={`evidence-url-${ms.id}`} className="mb-1 block">Link (starting with https://)</label>
                <input id={`evidence-url-${ms.id}`} name="url" type="url" required maxLength={500} className={input} />
              </div>
            )}
            <div className="flex flex-wrap gap-2">
              <Button type="submit" className="min-h-11" disabled={pending}>Save evidence</Button>
              <Button type="button" variant="outline" className="min-h-11" onClick={() => setAdding(false)}>Cancel</Button>
            </div>
          </form>
        ) : (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setAdding(true)}>
            Add evidence: {ms.title}
          </Button>
        ))}
    </div>
  );
}
