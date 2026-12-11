"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import {
  MODULE_KIND_LABEL,
  MODULE_STATUS_LABEL,
  moduleDuration,
  moduleProgressLabel,
  shortDate,
  type AssignedModuleView,
  type LibraryOptions,
  type MentorshipModule,
  type MentorshipWork,
  type ModuleItem,
  type ModuleItemKind,
  type ModulesMeta,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";
import { useWork } from "./mentorship-work";

/*
 * M7.6b "Modules" (M7_6_PLAN §4.3, §4.6, D-170, N7, N8, N11): the builder for a mentor's or an organisation's
 * modules, and the modules assigned in a mentorship. First data always comes from the server page (D-166).
 * Completing a module records taking part; it is never a score or a qualification.
 */

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";

type ModulePayload = { data: MentorshipModule; online_only_warning?: string | null };
type WorkPayload = { data: MentorshipWork; online_only_warning?: string | null };
type Opened = { data: { url: string; expires_at: string | null } };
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

function text(data: FormData, name: string): string | null {
  const v = String(data.get(name) ?? "").trim();
  return v === "" ? null : v;
}

/* The builder ------------------------------------------------------------------------------------- */

export function ModuleBuilder({
  initial,
  meta,
  base = "/mentorship/modules",
  organisation = null,
}: {
  initial: MentorshipModule[];
  meta: ModulesMeta;
  /** M7.6b: an organisation's modules under the Employer workspace. */
  base?: string;
  /** The organisation's name when a content manager keeps its modules. */
  organisation?: string | null;
}) {
  const [modules, setModules] = useState(initial);
  const [warning, setWarning] = useState<string | null>(null);
  const { result, pending, run } = useWork();
  const replace = (m: MentorshipModule) => setModules((rows) => rows.map((r) => (r.id === m.id ? m : r)));

  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const minutes = text(data, "estimated_minutes");
    void run(async () => {
      const res = await api.post<ModulePayload>(base, {
        title: String(data.get("title") ?? ""),
        description: text(data, "description"),
        objectives: text(data, "objectives"),
        estimated_minutes: minutes === null ? null : Number(minutes),
      });
      setModules((rows) => [res.data, ...rows]);
      setWarning(res.online_only_warning ?? null);
      form.reset();
      return "Draft module created. Add items, then publish it.";
    });
  }

  return (
    <Section
      id="modules"
      title={organisation ? "Organisation modules" : "My modules"}
      description={
        organisation
          ? `Ordered topics, resources, activities and questions that mentors affiliated with ${organisation} can assign in mentorships that came through it.`
          : "Ordered topics, resources, activities and questions you can assign to your own mentees."
      }
    >
      <Notice result={result} warning={warning} />
      <p className="mb-4 text-sm text-muted-foreground">{meta.disclaimer}</p>
      {modules.length === 0 ? (
        <p className="text-sm">No modules yet.</p>
      ) : (
        <ul className="space-y-3">
          {modules.map((m) => (
            <li key={m.id}>
              <ModuleCard module={m} meta={meta} base={`${base}/${m.id}`} organisation={organisation !== null} onChange={replace} />
            </li>
          ))}
        </ul>
      )}

      <form aria-label="New module" className="mt-6 space-y-3 border-t pt-5" onSubmit={create}>
        <h3 className="font-medium">Create a module</h3>
        <div>
          <label htmlFor="module-title" className="mb-1 block text-sm">Module title</label>
          <input id="module-title" name="title" required minLength={2} maxLength={150} className={input} />
        </div>
        <div>
          <label htmlFor="module-description" className="mb-1 block text-sm">Description (optional)</label>
          <textarea id="module-description" name="description" maxLength={1000} rows={2} className={area} />
        </div>
        <div>
          <label htmlFor="module-objectives" className="mb-1 block text-sm">What the mentee will be able to do (optional)</label>
          <textarea id="module-objectives" name="objectives" maxLength={1000} rows={2} className={area} />
        </div>
        <div>
          <label htmlFor="module-minutes" className="mb-1 block text-sm">Estimated time in minutes (optional)</label>
          <input id="module-minutes" name="estimated_minutes" type="number" min={5} max={6000} className={input} />
        </div>
        <Button type="submit" className="min-h-11" disabled={pending}>Create draft module</Button>
      </form>
    </Section>
  );
}

function ModuleCard({
  module: m,
  meta,
  base,
  organisation,
  onChange,
}: {
  module: MentorshipModule;
  meta: ModulesMeta;
  base: string;
  organisation: boolean;
  onChange: (m: MentorshipModule) => void;
}) {
  const [detail, setDetail] = useState<MentorshipModule | null>(null);
  const [expanded, setExpanded] = useState(false);
  const [editing, setEditing] = useState(false);
  const [kind, setKind] = useState<ModuleItemKind>("topic");
  const [warning, setWarning] = useState<string | null>(null);
  const { result, pending, run } = useWork();
  const shown = detail ?? m;
  const editable = m.can.includes("edit");
  const applied = (res: ModulePayload, message: string | null) => {
    onChange(res.data);
    setDetail(res.data);
    setWarning(res.online_only_warning ?? null);
    return message;
  };

  // Items are loaded when the module is opened: a click, never the page load.
  function toggle() {
    if (expanded) return setExpanded(false);
    void run(async () => {
      setDetail((await api.get<ModulePayload>(base)).data);
      setExpanded(true);
      return null;
    });
  }
  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const minutes = text(data, "estimated_minutes");
    void run(async () => {
      const message = applied(
        await api.put<ModulePayload>(base, {
          title: String(data.get("title") ?? ""),
          description: text(data, "description"),
          objectives: text(data, "objectives"),
          estimated_minutes: minutes === null ? null : Number(minutes),
        }),
        "Saved.",
      );
      setEditing(false);
      return message;
    });
  }
  function addItem(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    void run(async () => {
      const message = applied(
        await api.post<ModulePayload>(`${base}/items`, {
          kind,
          title: String(data.get("title") ?? ""),
          body: text(data, "body"),
          material_id: kind === "resource" ? text(data, "material_id") : null,
          required: data.get("required") === "on",
        }),
        "Item added.",
      );
      setExpanded(true);
      form.reset();
      setKind("topic");
      return message;
    });
  }
  function move(item: ModuleItem, direction: "up" | "down") {
    void run(async () => applied(await api.post<ModulePayload>(`${base}/items/${item.id}/move`, { direction }), null));
  }
  function remove(item: ModuleItem) {
    void run(async () => applied(await api.delete<ModulePayload>(`${base}/items/${item.id}`), m.published_at ? "Item removed. Progress already recorded on it is kept." : "Item removed."));
  }
  function publish() {
    void run(async () => applied(await api.post<ModulePayload>(`${base}/publish`), organisation ? "Published. Affiliated mentors can now assign it." : "Published. You can now assign it to your mentees."));
  }
  function archive() {
    void run(async () => applied(await api.post<ModulePayload>(`${base}/archive`), "Archived. Mentees already working through it keep it."));
  }

  const items = shown.items ?? [];

  return (
    <div className="rounded-md border p-3 text-sm">
      <p className="break-words">
        <span className="font-medium">{m.title}</span> · {MODULE_STATUS_LABEL[m.status]} · {m.item_count} {m.item_count === 1 ? "item" : "items"}
        {m.published_at && m.revision > 1 && ` · revision ${m.revision}`}
        {m.estimated_minutes !== null && ` · about ${moduleDuration(m.estimated_minutes)}`}
      </p>
      <p className="text-muted-foreground">
        {m.open_assignments !== null && `Assigned in ${m.open_assignments} ${m.open_assignments === 1 ? "mentorship" : "mentorships"}`}
        {organisation && `Added by ${m.added_by ?? "a former member"}`}
        {m.updated_at && ` · updated ${shortDate(m.updated_at)}`}
      </p>
      <div className="mt-2">
        <Notice result={result} warning={warning} />
      </div>
      <div className="flex flex-wrap gap-2">
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={toggle} aria-expanded={expanded}>
          {expanded ? "Hide items" : "Items"}: {m.title}
        </Button>
        {editable && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setEditing(!editing)}>
            Edit: {m.title}
          </Button>
        )}
        {m.can.includes("publish") && (
          <Button type="button" className="min-h-11" disabled={pending} onClick={publish}>
            Publish: {m.title}
          </Button>
        )}
        {m.can.includes("archive") && (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={archive}>
            Archive: {m.title}
          </Button>
        )}
      </div>

      {editing && (
        <form aria-label={`Edit module ${m.title}`} className="mt-3 space-y-2" onSubmit={save}>
          <div>
            <label htmlFor={`module-title-${m.id}`} className="mb-1 block">Module title</label>
            <input id={`module-title-${m.id}`} name="title" required minLength={2} maxLength={150} defaultValue={m.title} className={input} />
          </div>
          <div>
            <label htmlFor={`module-description-${m.id}`} className="mb-1 block">Description</label>
            <textarea id={`module-description-${m.id}`} name="description" maxLength={1000} rows={2} defaultValue={m.description ?? ""} className={area} />
          </div>
          <div>
            <label htmlFor={`module-objectives-${m.id}`} className="mb-1 block">What the mentee will be able to do</label>
            <textarea id={`module-objectives-${m.id}`} name="objectives" maxLength={1000} rows={2} defaultValue={m.objectives ?? ""} className={area} />
          </div>
          <div>
            <label htmlFor={`module-minutes-${m.id}`} className="mb-1 block">Estimated time in minutes</label>
            <input id={`module-minutes-${m.id}`} name="estimated_minutes" type="number" min={5} max={6000} defaultValue={m.estimated_minutes ?? ""} className={input} />
          </div>
          {m.status === "published" && <p className="text-muted-foreground">Saving a published module starts a new revision.</p>}
          <Button type="submit" className="min-h-11" disabled={pending}>Save module</Button>
        </form>
      )}

      {expanded && (
        <div className="mt-3 space-y-3 border-t pt-3">
          {items.length === 0 ? (
            <p>No items yet.</p>
          ) : (
            <ol className="space-y-2">
              {items.map((item, i) => (
                <li key={item.id} className="rounded-md border p-2">
                  <p className="break-words">
                    {i + 1}. <span className="font-medium">{item.title}</span> · {MODULE_KIND_LABEL[item.kind]}
                    {!item.required && " · optional"}
                    {item.material && ` · uses "${item.material.title}"`}
                    {item.material?.status === "archived" && " (archived in the library)"}
                  </p>
                  {item.body && <p className="whitespace-pre-line break-words text-muted-foreground">{item.body}</p>}
                  {editable && (
                    <div className="mt-2 flex flex-wrap gap-2">
                      <Button type="button" variant="outline" className="min-h-11" disabled={pending || i === 0} onClick={() => move(item, "up")}>
                        Move up: {item.title}
                      </Button>
                      <Button type="button" variant="outline" className="min-h-11" disabled={pending || i === items.length - 1} onClick={() => move(item, "down")}>
                        Move down: {item.title}
                      </Button>
                      <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => remove(item)}>
                        Remove: {item.title}
                      </Button>
                    </div>
                  )}
                </li>
              ))}
            </ol>
          )}
        </div>
      )}

      {editable && expanded && items.length < meta.max_items && (
        <form aria-label={`New item for ${m.title}`} className="mt-3 space-y-2 border-t pt-3" onSubmit={addItem}>
          <h4 className="font-medium">Add an item</h4>
          <div>
            <label htmlFor={`item-kind-${m.id}`} className="mb-1 block">Kind of item</label>
            <select id={`item-kind-${m.id}`} className={input} value={kind} onChange={(e) => setKind(e.target.value as ModuleItemKind)}>
              {(Object.keys(MODULE_KIND_LABEL) as ModuleItemKind[]).map((k) => (
                <option key={k} value={k}>{MODULE_KIND_LABEL[k]}</option>
              ))}
            </select>
          </div>
          {kind === "resource" &&
            (meta.materials.length === 0 ? (
              <p>Add an item to the library first; a resource uses a library item.</p>
            ) : (
              <div>
                <label htmlFor={`item-material-${m.id}`} className="mb-1 block">Library item</label>
                <select id={`item-material-${m.id}`} name="material_id" required className={input} defaultValue="">
                  <option value="" disabled>Choose a library item</option>
                  {meta.materials.map((x) => (
                    <option key={x.id} value={x.id}>{x.title}</option>
                  ))}
                </select>
              </div>
            ))}
          <div>
            <label htmlFor={`item-title-${m.id}`} className="mb-1 block">{kind === "reflection" ? "Question" : "Item title"}</label>
            <input id={`item-title-${m.id}`} name="title" required minLength={2} maxLength={150} className={input} />
          </div>
          <div>
            <label htmlFor={`item-body-${m.id}`} className="mb-1 block">Instructions or notes (optional)</label>
            <textarea id={`item-body-${m.id}`} name="body" maxLength={4000} rows={3} className={area} />
          </div>
          <label className="flex min-h-11 items-center gap-2">
            <input type="checkbox" name="required" defaultChecked className="size-5" />
            Required to complete the module
          </label>
          <Button type="submit" className="min-h-11" disabled={pending || (kind === "resource" && meta.materials.length === 0)}>
            Add item
          </Button>
        </form>
      )}
    </div>
  );
}

/* Modules in a mentorship ------------------------------------------------------------------------- */

export function AssignedModules({
  m,
  onChange,
  options = null,
  disclaimer,
  open = defaultOpen,
}: {
  m: MentorshipWork;
  onChange: (p: WorkPayload) => void;
  /** What the mentor may still assign here, loaded by the server page (own and, N9, the organisation's). */
  options?: LibraryOptions["modules"] | null;
  disclaimer: string;
  open?: Opener;
}) {
  const { result, pending, run } = useWork();
  const [warning, setWarning] = useState<string | null>(null);
  const [assignable, setAssignable] = useState(options ?? []);
  const isMentor = m.role === "mentor";
  const ended = m.status === "completed" || m.status === "cancelled";

  function assign(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const moduleId = String(new FormData(event.currentTarget).get("module_id") ?? "");
    void run(async () => {
      onChange(await api.post<WorkPayload>(`/mentorship/mentorships/${m.id}/modules`, { module_id: moduleId }));
      setAssignable((rows) => rows.filter((x) => x.id !== moduleId));
      return "Assigned. Your mentee has been told by email.";
    });
  }
  function withdraw(a: AssignedModuleView) {
    void run(async () => {
      onChange(await api.delete<WorkPayload>(`/mentorship/module-assignments/${a.id}`));
      return "Module withdrawn. Your mentee keeps what they recorded but can no longer work on it.";
    });
  }
  function mark(a: AssignedModuleView, itemId: string, done: boolean, answer?: string | null, share?: boolean) {
    void run(async () => {
      const res = await api.post<WorkPayload>(`/mentorship/module-assignments/${a.id}/items/${itemId}/${done ? "done" : "undone"}`, done ? { answer: answer ?? null, share: share ?? false } : {});
      onChange(res);
      setWarning(res.online_only_warning ?? null);
      return done ? "Marked done." : "Marked not done yet.";
    });
  }
  function openResource(a: AssignedModuleView, itemId: string, kind: "file" | "link") {
    void run(async () => {
      const res = await api.post<Opened>(`/mentorship/module-assignments/${a.id}/items/${itemId}/download`);
      open(res.data.url, res.data.expires_at === null ? "link" : kind);
      return null;
    });
  }
  function answer(a: AssignedModuleView, itemId: string, event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    mark(a, itemId, true, String(data.get("answer") ?? ""), data.get("share") === "on");
  }

  return (
    <Section
      id="modules"
      title="Modules"
      description={
        isMentor
          ? "Modules you assigned, with the mentee's progress. You see answers only when your mentee chooses to share them."
          : "Modules your mentor assigned to you. Your mentor sees which items you have done, and your answers only if you share them."
      }
    >
      <Notice result={result} warning={warning} />
      <p className="mb-4 text-sm text-muted-foreground">{disclaimer}</p>
      {m.modules.length === 0 ? (
        <p className="text-sm">No modules have been assigned.</p>
      ) : (
        <ul className="space-y-3">
          {m.modules.map((a) => (
            <li key={a.id} className="rounded-md border p-3 text-sm">
              <p className="break-words">
                <span className="font-medium">{a.title}</span>
                {a.from_organisation && " · from the organisation"}
                {a.from_programme && " · from the programme"}
                {a.estimated_minutes !== null && ` · about ${moduleDuration(a.estimated_minutes)}`}
                {!a.available && " · No longer available"}
              </p>
              <p className="text-muted-foreground">
                Assigned {shortDate(a.assigned_at)} · {moduleProgressLabel(a.progress)}
                {a.complete && " · Completed"}
              </p>
              {a.objectives && a.available && <p className="mt-1 break-words">{a.objectives}</p>}
              <ol className="mt-2 space-y-2">
                {a.items.map((item, i) => (
                  <li key={item.id} className="rounded-md border p-2">
                    <p className="break-words">
                      {i + 1}. <span className="font-medium">{item.title}</span> · {MODULE_KIND_LABEL[item.kind]}
                      {!item.required && " · optional"}
                      {item.archived && " · removed from the module"}
                      {" · "}
                      {item.done_at ? `Done ${shortDate(item.done_at)}` : "Not done yet"}
                    </p>
                    {item.body && <p className="whitespace-pre-line break-words text-muted-foreground">{item.body}</p>}
                    {item.answer !== null && (
                      <p className="mt-1 whitespace-pre-line break-words">
                        {isMentor ? "Shared answer: " : item.answer_shared ? "Your answer (shared with your mentor): " : "Your answer (only you can see it): "}
                        {item.answer}
                      </p>
                    )}
                    {item.can.length > 0 && (
                      <div className="mt-2 flex flex-wrap gap-2">
                        {item.can.includes("open") && item.material && (
                          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openResource(a, item.id, item.material!.kind)}>
                            Open: {item.material.title}
                          </Button>
                        )}
                        {item.can.includes("done") && item.kind !== "reflection" && (
                          <Button type="button" className="min-h-11" disabled={pending} onClick={() => mark(a, item.id, true)}>
                            Mark done: {item.title}
                          </Button>
                        )}
                        {item.can.includes("undone") && (
                          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => mark(a, item.id, false)}>
                            Not done yet: {item.title}
                          </Button>
                        )}
                      </div>
                    )}
                    {!isMentor && item.kind === "reflection" && (item.can.includes("done") || item.can.includes("undone")) && (
                      <form aria-label={`Answer: ${item.title}`} className="mt-2 space-y-2" onSubmit={(e) => answer(a, item.id, e)}>
                        <div>
                          <label htmlFor={`answer-${a.id}-${item.id}`} className="mb-1 block">Your answer</label>
                          <textarea id={`answer-${a.id}-${item.id}`} name="answer" required maxLength={2000} rows={3} defaultValue={item.answer ?? ""} className={area} />
                        </div>
                        <label className="flex min-h-11 items-center gap-2">
                          <input type="checkbox" name="share" defaultChecked={item.answer_shared} className="size-5" />
                          Share this answer with my mentor
                        </label>
                        <Button type="submit" className="min-h-11" disabled={pending}>Save answer and mark done</Button>
                      </form>
                    )}
                  </li>
                ))}
              </ol>
              {a.can.includes("withdraw") && (
                <div className="mt-2">
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => withdraw(a)}>
                    Withdraw module: {a.title}
                  </Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {isMentor && !ended && options !== null && (
        <form aria-label="Assign a module" className="mt-4 space-y-2 border-t pt-4 text-sm" onSubmit={assign}>
          {assignable.length === 0 ? (
            <p>No published module is ready to assign here. Build modules under My modules in your mentor workspace.</p>
          ) : (
            <>
              <label htmlFor={`assign-module-${m.id}`} className="block">Module</label>
              <select id={`assign-module-${m.id}`} name="module_id" required className={input} defaultValue="">
                <option value="" disabled>Choose a module</option>
                {assignable.map((x) => (
                  <option key={x.id} value={x.id}>
                    {x.title}
                    {x.from_organisation ? " (organisation)" : ""}
                  </option>
                ))}
              </select>
              <Button type="submit" className="min-h-11" disabled={pending}>Assign to {m.other}</Button>
            </>
          )}
        </form>
      )}
    </Section>
  );
}
