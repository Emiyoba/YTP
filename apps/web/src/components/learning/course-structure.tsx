"use client";

import { ArrowDownIcon, ArrowUpIcon } from "lucide-react";
import { useState, type FormEvent, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { ItemView } from "@/components/learning/course-preview";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api-client";
import { API_COURSES, ITEM_KIND_LABEL, moved, orderOf, QUESTION_KIND_LABEL, SCAN_LABEL, type AuthoringOptions, type Course, type CourseItem, type CourseModule, type CourseQuiz, type ItemKind, type QuestionKind, type QuizQuestion } from "@/lib/courses";
import { precheck } from "@/lib/documents";
import { uploadFile } from "@/lib/upload";

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const ACCEPT = ".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png";

type Save = (next: Course) => void;

/**
 * The draft's structure (M8.3 §4.4): modules → lessons → items, each with "Move up", "Move down", "Edit" and
 * "Remove" (no drag and drop, so it works by keyboard and on a phone). Every change returns the whole course.
 */
export function CourseStructure({ course, options, onChange }: { course: Course; options: AuthoringOptions; onChange: Save }) {
  const base = `${API_COURSES}/${course.id}`;
  const canWrite = course.editable;
  const action = useCourseAction();

  async function reorder(modules: CourseModule[]) {
    await action.run(async () => {
      onChange((await api.put<{ data: Course }>(`${base}/order`, orderOf(modules))).data);
      return "Order saved.";
    });
  }

  return (
    <div className="space-y-6">
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {course.modules.length === 0 && <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No modules yet. Add the first one below.</p>}
      <ol aria-label="Modules" className="space-y-6">
        {course.modules.map((m, mi) => (
          <li key={m.id}>
            <section aria-label={`Module ${mi + 1}: ${m.title}`} className="space-y-4 rounded-xl border bg-card p-4 sm:p-5">
              <PartHeader
                kind="module"
                label={`Module ${mi + 1}`}
                title={m.title}
                summary={m.summary}
                canWrite={canWrite}
                first={mi === 0}
                last={mi === course.modules.length - 1}
                pending={action.pending}
                onMove={(by) => void reorder(moved(course.modules, mi, by))}
                editPath={`${base}/modules/${m.id}`}
                onChange={onChange}
              />
              <ol aria-label={`Lessons of ${m.title}`} className="space-y-4">
                {m.lessons.map((l, li) => (
                  <li key={l.id} className="space-y-3 border-l-2 pl-3 sm:pl-4">
                    <PartHeader
                      kind="lesson"
                      label={`Lesson ${li + 1}`}
                      title={l.title}
                      summary={l.summary}
                      canWrite={canWrite}
                      first={li === 0}
                      last={li === m.lessons.length - 1}
                      pending={action.pending}
                      onMove={(by) => void reorder(course.modules.map((x) => (x.id === m.id ? { ...x, lessons: moved(x.lessons, li, by) } : x)))}
                      editPath={`${base}/lessons/${l.id}`}
                      onChange={onChange}
                    />
                    <ol aria-label={`Items of ${l.title}`} className="space-y-3">
                      {l.items.map((item, ii) => (
                        <li key={item.id}>
                          <ItemRow
                            item={item}
                            base={base}
                            canWrite={canWrite}
                            first={ii === 0}
                            last={ii === l.items.length - 1}
                            pending={action.pending}
                            onMove={(by) =>
                              void reorder(
                                course.modules.map((x) => (x.id !== m.id ? x : { ...x, lessons: x.lessons.map((y) => (y.id === l.id ? { ...y, items: moved(y.items, ii, by) } : y)) })),
                              )
                            }
                            options={options}
                            onChange={onChange}
                          />
                        </li>
                      ))}
                    </ol>
                    {canWrite && l.items.length < options.limits.items && <AddItem lessonTitle={l.title} path={`${base}/lessons/${l.id}/items`} uploadPath={`${base}/files`} options={options} onChange={onChange} />}
                  </li>
                ))}
              </ol>
              {canWrite && m.lessons.length < options.limits.lessons && <AddPart kind="lesson" parentTitle={m.title} path={`${base}/modules/${m.id}/lessons`} onChange={onChange} />}
            </section>
          </li>
        ))}
      </ol>
      {canWrite && course.modules.length < options.limits.modules && <AddPart kind="module" parentTitle={course.version.title} path={`${base}/modules`} onChange={onChange} />}
    </div>
  );
}

function MoveButtons({ name, first, last, pending, onMove }: { name: string; first: boolean; last: boolean; pending: boolean; onMove: (by: -1 | 1) => void }) {
  return (
    <>
      <Button type="button" variant="outline" size="icon" className="size-11" disabled={first || pending} onClick={() => onMove(-1)} aria-label={`Move ${name} up`}>
        <ArrowUpIcon aria-hidden />
      </Button>
      <Button type="button" variant="outline" size="icon" className="size-11" disabled={last || pending} onClick={() => onMove(1)} aria-label={`Move ${name} down`}>
        <ArrowDownIcon aria-hidden />
      </Button>
    </>
  );
}

/** A module's or lesson's heading row, with its edit form and remove button. */
function PartHeader(props: {
  kind: "module" | "lesson";
  label: string;
  title: string;
  summary: string | null;
  canWrite: boolean;
  first: boolean;
  last: boolean;
  pending: boolean;
  onMove: (by: -1 | 1) => void;
  editPath: string;
  onChange: Save;
}) {
  const [editing, setEditing] = useState(false);
  const action = useCourseAction();
  const name = `${props.kind} ${props.title}`;
  const Heading = props.kind === "module" ? "h3" : "h4";

  async function remove() {
    const warning = props.kind === "module" ? "Remove this module with all its lessons and items?" : "Remove this lesson with all its items?";
    if (!window.confirm(warning)) return;
    await action.run(async () => props.onChange((await api.delete<{ data: Course }>(props.editPath)).data));
  }

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <Heading className={props.kind === "module" ? "font-semibold break-words text-brand-navy" : "font-medium break-words"}>
            {props.label}: {props.title}
          </Heading>
          {props.summary && <p className="text-sm break-words text-muted-foreground">{props.summary}</p>}
        </div>
        {props.canWrite && (
          <div className="flex flex-wrap gap-2">
            <MoveButtons name={name} first={props.first} last={props.last} pending={props.pending || action.pending} onMove={props.onMove} />
            <Button type="button" variant="outline" className="min-h-11" aria-expanded={editing} onClick={() => setEditing((v) => !v)}>
              Edit {name}
            </Button>
            <Button type="button" variant="outline" className="min-h-11 border-red-300 text-red-800 hover:bg-red-50 hover:text-red-900" disabled={action.pending} onClick={() => void remove()}>
              Remove {name}
            </Button>
          </div>
        )}
      </div>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {editing && (
        <PartForm
          formName={`Change ${name}`}
          idPrefix={`edit-${props.editPath.replace(/\W+/g, "-")}`}
          initial={{ title: props.title, summary: props.summary }}
          submitLabel="Save"
          onSave={async (data) => {
            props.onChange((await api.put<{ data: Course }>(props.editPath, data)).data);
            setEditing(false);
          }}
        />
      )}
    </div>
  );
}

function AddPart({ kind, parentTitle, path, onChange }: { kind: "module" | "lesson"; parentTitle: string; path: string; onChange: Save }) {
  const [open, setOpen] = useState(false);
  if (!open) {
    return (
      <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(true)}>
        {kind === "module" ? "Add a module" : `Add a lesson to ${parentTitle}`}
      </Button>
    );
  }
  return (
    <PartForm
      formName={kind === "module" ? "New module" : `New lesson in ${parentTitle}`}
      idPrefix={`new-${kind}-${path.replace(/\W+/g, "-")}`}
      initial={{ title: "", summary: null }}
      submitLabel={kind === "module" ? "Add module" : "Add lesson"}
      onSave={async (data) => {
        onChange((await api.post<{ data: Course }>(path, data)).data);
        setOpen(false);
      }}
      onCancel={() => setOpen(false)}
    />
  );
}

function PartForm(props: {
  formName: string;
  idPrefix: string;
  initial: { title: string; summary: string | null };
  submitLabel: string;
  onSave: (data: { title: string; summary: string | null }) => Promise<void>;
  onCancel?: () => void;
}) {
  const action = useCourseAction();
  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const summary = String(f.get("summary") ?? "").trim();
    void action.run(() => props.onSave({ title: String(f.get("title") ?? "").trim(), summary: summary === "" ? null : summary }));
  }
  return (
    <form aria-label={props.formName} onSubmit={submit} className="space-y-3 rounded-lg border bg-muted/30 p-3" noValidate>
      {action.message?.tone === "error" && <FormMessage tone="error">{action.message.text}</FormMessage>}
      <Labelled id={`${props.idPrefix}-title`} label="Title" error={action.errors.title}>
        <input id={`${props.idPrefix}-title`} name="title" defaultValue={props.initial.title} maxLength={120} required className={input} aria-invalid={action.errors.title ? true : undefined} />
      </Labelled>
      <Labelled id={`${props.idPrefix}-summary`} label="Short description (optional)" error={action.errors.summary}>
        <textarea id={`${props.idPrefix}-summary`} name="summary" defaultValue={props.initial.summary ?? ""} maxLength={500} rows={2} className={area} />
      </Labelled>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" className="min-h-11" disabled={action.pending}>
          {action.pending ? "Saving…" : props.submitLabel}
        </Button>
        {props.onCancel && (
          <Button type="button" variant="ghost" className="min-h-11" onClick={props.onCancel}>
            Cancel
          </Button>
        )}
      </div>
    </form>
  );
}

function Labelled({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      {children}
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

function ItemRow(props: {
  item: CourseItem;
  base: string;
  canWrite: boolean;
  first: boolean;
  last: boolean;
  pending: boolean;
  onMove: (by: -1 | 1) => void;
  options: AuthoringOptions;
  onChange: Save;
}) {
  const { item } = props;
  const [editing, setEditing] = useState(false);
  const action = useCourseAction();
  const name = `item ${item.title}`;

  async function remove() {
    if (!window.confirm("Remove this item?")) return;
    await action.run(async () => props.onChange((await api.delete<{ data: Course }>(`${props.base}/items/${item.id}`)).data));
  }

  async function openFile() {
    if (!item.file) return;
    await action.run(async () => {
      const res = await api.post<{ data: { url: string } }>(`${props.base}/files/${item.file!.document_id}/link`);
      window.open(res.data.url, "_blank", "noopener");
    });
  }

  return (
    <div className="space-y-2">
      <ItemView item={item} questions={!(item.kind === "quiz" && props.canWrite)} />
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      <div className="flex flex-wrap gap-2">
        {item.kind === "file" && item.file?.scan_status === "clean" && (
          <Button type="button" variant="outline" className="min-h-11" onClick={() => void openFile()}>
            Open {item.file.name ?? "the file"}
          </Button>
        )}
        {props.canWrite && (
          <>
            <MoveButtons name={name} first={props.first} last={props.last} pending={props.pending || action.pending} onMove={props.onMove} />
            <Button type="button" variant="outline" className="min-h-11" aria-expanded={editing} onClick={() => setEditing((v) => !v)}>
              Edit {name}
            </Button>
            <Button type="button" variant="outline" className="min-h-11 border-red-300 text-red-800 hover:bg-red-50 hover:text-red-900" disabled={action.pending} onClick={() => void remove()}>
              Remove {name}
            </Button>
          </>
        )}
      </div>
      {item.kind === "quiz" && item.quiz && props.canWrite && <QuizQuestions item={item} quiz={item.quiz} base={props.base} options={props.options} onChange={props.onChange} />}
      {editing && (
        <ItemForm
          formName={`Change ${name}`}
          kind={item.kind}
          initial={item}
          uploadPath={`${props.base}/files`}
          options={props.options}
          submitLabel="Save item"
          onSave={async (data) => {
            props.onChange((await api.put<{ data: Course }>(`${props.base}/items/${item.id}`, data)).data);
            setEditing(false);
          }}
          onCancel={() => setEditing(false)}
        />
      )}
    </div>
  );
}

function AddItem({ lessonTitle, path, uploadPath, options, onChange }: { lessonTitle: string; path: string; uploadPath: string; options: AuthoringOptions; onChange: Save }) {
  const [kind, setKind] = useState<ItemKind | null>(null);
  const id = `add-kind-${path.replace(/\W+/g, "-")}`;
  if (kind === null) {
    return (
      <div className="flex flex-wrap items-end gap-2">
        <div className="space-y-1.5">
          <Label htmlFor={id}>Add an item to {lessonTitle}</Label>
          <select id={id} defaultValue="" className={input} onChange={(e) => e.target.value && setKind(e.target.value as ItemKind)}>
            <option value="" disabled>
              Choose what kind of item
            </option>
            {(Object.keys(ITEM_KIND_LABEL) as ItemKind[]).map((k) => (
              <option key={k} value={k}>
                {ITEM_KIND_LABEL[k]}
              </option>
            ))}
          </select>
        </div>
      </div>
    );
  }
  return (
    <ItemForm
      formName={`New ${ITEM_KIND_LABEL[kind].toLowerCase()} in ${lessonTitle}`}
      kind={kind}
      initial={null}
      uploadPath={uploadPath}
      options={options}
      submitLabel="Add item"
      onSave={async (data) => {
        onChange((await api.post<{ data: Course }>(path, { kind, ...data })).data);
        setKind(null);
      }}
      onCancel={() => setKind(null)}
    />
  );
}

/** The fields of one item kind (R5 to R7, C3 to C5). A file is uploaded first, then the item saved with it. */
function ItemForm(props: {
  formName: string;
  kind: ItemKind;
  initial: CourseItem | null;
  uploadPath: string;
  options: AuthoringOptions;
  submitLabel: string;
  onSave: (data: Record<string, unknown>) => Promise<void>;
  onCancel: () => void;
}) {
  const { kind, initial } = props;
  const action = useCourseAction();
  const [progress, setProgress] = useState<number | null>(null);
  const p = `item-${props.formName.replace(/\W+/g, "-").toLowerCase()}`;

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => {
      const v = String(f.get(k) ?? "").trim();
      return v === "" ? null : v;
    };
    void action.run(async () => {
      const data: Record<string, unknown> = { title: text("title"), required: f.get("required") === "on" };
      if (kind === "text") data.body = text("body");
      if (kind === "video" || kind === "link") {
        data.url = text("url");
        data.summary = text("summary");
      }
      if (kind === "quiz") {
        // K4, K5, K11.
        data.pass_mark = Number(f.get("pass_mark") ?? 70);
        const max = String(f.get("max_attempts") ?? "");
        data.max_attempts = max === "" ? null : Number(max);
        data.is_final = f.get("is_final") === "on";
      }
      if (kind === "file") {
        data.file_mode = f.get("file_mode") === "download" ? "download" : "view";
        const file = f.get("file");
        if (file instanceof File && file.size > 0) {
          const problem = precheck(file);
          if (problem) throw new Error(problem);
          setProgress(0);
          const res = await uploadFile<{ data: { document_id: string } }>(props.uploadPath, file, { onProgress: setProgress });
          data.document_id = res.data.document_id;
        } else if (!initial) {
          throw new Error("Choose a PDF, JPG or PNG file.");
        }
      }
      await props.onSave(data);
    });
  }

  return (
    <form aria-label={props.formName} onSubmit={submit} className="space-y-3 rounded-lg border bg-muted/30 p-3" noValidate>
      {action.message?.tone === "error" && <FormMessage tone="error">{action.message.text}</FormMessage>}
      <Labelled id={`${p}-title`} label="Item title" error={action.errors.title}>
        <input id={`${p}-title`} name="title" defaultValue={initial?.title ?? ""} maxLength={120} required className={input} />
      </Labelled>
      {kind === "text" && (
        <Labelled id={`${p}-body`} label="Text" hint='Plain text. Leave a blank line between paragraphs; start a line with "- " for a bullet. Web addresses become links.' error={action.errors.body}>
          <textarea id={`${p}-body`} name="body" defaultValue={initial?.body ?? ""} maxLength={20000} rows={8} className={area} />
        </Labelled>
      )}
      {kind === "file" && (
        <>
          {initial?.file && (
            <p className="text-sm">
              Current file: {initial.file.name ?? "File"} ({SCAN_LABEL[initial.file.scan_status]}). Choose another to replace it.
            </p>
          )}
          <Labelled id={`${p}-file`} label={initial ? "Replace the file (optional)" : "File"} hint="PDF, JPG or PNG, 5 MB at most. Every file is checked for security before anyone can open it." error={action.errors.file ?? action.errors.document_id}>
            <input id={`${p}-file`} name="file" type="file" accept={ACCEPT} className="block min-h-11 w-full text-sm" />
          </Labelled>
          {progress !== null && <p className="text-sm text-muted-foreground">Uploading… {progress}%</p>}
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">How learners get it</legend>
            {(["view", "download"] as const).map((mode) => (
              <label key={mode} className="flex min-h-11 items-center gap-2 text-sm">
                <input type="radio" name="file_mode" value={mode} defaultChecked={(initial?.file?.mode ?? "view") === mode} className="size-5" />
                {mode === "view" ? "View in the browser (it can still be copied)" : "Downloadable"}
              </label>
            ))}
          </fieldset>
        </>
      )}
      {(kind === "video" || kind === "link") && (
        <>
          <Labelled
            id={`${p}-url`}
            label={kind === "video" ? "Video address" : "Website address"}
            hint={kind === "video" ? `From ${props.options.video_hosts.map((h) => h.name).join(" or ")}. Learners open it on that site.` : "Starts with https://. Learners are told it opens another website."}
            error={action.errors.url}
          >
            <input id={`${p}-url`} name="url" type="url" inputMode="url" defaultValue={initial?.source_url ?? initial?.url ?? ""} maxLength={500} className={input} />
          </Labelled>
          <Labelled
            id={`${p}-summary`}
            label={kind === "video" ? "Summary of the video" : "Note for learners (optional)"}
            hint={kind === "video" ? "At least 20 characters, so the lesson works on a slow connection and with a screen reader." : undefined}
            error={action.errors.summary}
          >
            <textarea id={`${p}-summary`} name="summary" defaultValue={initial?.summary ?? ""} maxLength={2000} rows={3} className={area} />
          </Labelled>
        </>
      )}
      {kind === "quiz" && (
        <>
          <Labelled id={`${p}-pass`} label="Pass mark (%)" hint="Between 50 and 100. Learners pass when their score is at or above it." error={action.errors.pass_mark}>
            <input id={`${p}-pass`} name="pass_mark" type="number" inputMode="numeric" min={50} max={100} defaultValue={initial?.quiz?.pass_mark ?? 70} className={input} />
          </Labelled>
          <Labelled id={`${p}-attempts`} label="Attempts allowed" hint="Only submitted attempts count. Learners who use them all without passing can't complete this version." error={action.errors.max_attempts}>
            <select id={`${p}-attempts`} name="max_attempts" defaultValue={initial?.quiz ? String(initial.quiz.max_attempts ?? "") : "3"} className={input}>
              {Array.from({ length: 10 }, (_, n) => n + 1).map((n) => (
                <option key={n} value={n}>
                  {n}
                </option>
              ))}
              <option value="">Any number</option>
            </select>
          </Labelled>
          <label className="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" name="is_final" defaultChecked={initial?.quiz?.is_final ?? false} className="size-5" />
            This is the final quiz (one per course; it must be required)
          </label>
          {action.errors.is_final && <p className="text-sm text-destructive">{action.errors.is_final}</p>}
        </>
      )}
      <label className="flex min-h-11 items-center gap-2 text-sm">
        <input type="checkbox" name="required" defaultChecked={initial?.required ?? true} className="size-5" />
        Learners must complete this item
      </label>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" className="min-h-11" disabled={action.pending}>
          {action.pending ? "Saving…" : props.submitLabel}
        </Button>
        <Button type="button" variant="ghost" className="min-h-11" onClick={props.onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

type OptionDraft = { text: string; is_correct: boolean };

/**
 * M8.7 (K1, K2): a quiz's questions in a draft, each with its options and right answers. "Move up", "Move down",
 * "Edit" and "Remove" per question, like the rest of the structure. Each question is saved whole, with its options.
 */
function QuizQuestions({ item, quiz, base, options, onChange }: { item: CourseItem; quiz: CourseQuiz; base: string; options: AuthoringOptions; onChange: Save }) {
  const action = useCourseAction();
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);

  async function move(index: number, by: -1 | 1) {
    await action.run(async () => {
      const ids = moved(quiz.questions, index, by).map((q) => q.id);
      onChange((await api.put<{ data: Course }>(`${base}/items/${item.id}/questions/order`, { question_ids: ids })).data);
      return "Order saved.";
    });
  }

  async function remove(q: QuizQuestion, n: number) {
    if (!window.confirm(`Remove question ${n}?`)) return;
    await action.run(async () => onChange((await api.delete<{ data: Course }>(`${base}/questions/${q.id}`)).data));
  }

  return (
    <section aria-label={`Questions of ${item.title}`} className="space-y-3 rounded-lg border p-3">
      <h5 className="font-medium">Questions ({quiz.questions.length})</h5>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {quiz.questions.length === 0 && <p className="text-sm text-muted-foreground">No questions yet. A quiz needs at least one before the course can be sent for review.</p>}
      <ol className="space-y-3">
        {quiz.questions.map((q, i) => (
          <li key={q.id} className="space-y-2 rounded-md border bg-card p-3">
            <p className="text-sm font-medium break-words">
              {i + 1}. {q.text} <span className="font-normal text-muted-foreground">({QUESTION_KIND_LABEL[q.kind]})</span>
            </p>
            <ul className="space-y-1 text-sm">
              {q.options.map((o) => (
                <li key={o.id} className="break-words">
                  {o.text}
                  {o.is_correct && <span className="font-medium text-green-800"> (right answer)</span>}
                </li>
              ))}
            </ul>
            {q.explanation && <p className="text-sm text-muted-foreground">Explanation: {q.explanation}</p>}
            <div className="flex flex-wrap gap-2">
              <MoveButtons name={`question ${i + 1}`} first={i === 0} last={i === quiz.questions.length - 1} pending={action.pending} onMove={(by) => void move(i, by)} />
              <Button type="button" variant="outline" className="min-h-11" aria-expanded={editing === q.id} onClick={() => setEditing(editing === q.id ? null : q.id)}>
                Edit question {i + 1}
              </Button>
              <Button type="button" variant="outline" className="min-h-11 border-red-300 text-red-800 hover:bg-red-50 hover:text-red-900" disabled={action.pending} onClick={() => void remove(q, i + 1)}>
                Remove question {i + 1}
              </Button>
            </div>
            {editing === q.id && (
              <QuestionForm
                formName={`Change question ${i + 1} of ${item.title}`}
                initial={q}
                maxOptions={options.limits.options}
                onSave={async (data) => {
                  onChange((await api.put<{ data: Course }>(`${base}/questions/${q.id}`, data)).data);
                  setEditing(null);
                }}
                onCancel={() => setEditing(null)}
              />
            )}
          </li>
        ))}
      </ol>
      {quiz.questions.length < options.limits.questions &&
        (adding ? (
          <QuestionForm
            formName={`New question in ${item.title}`}
            initial={null}
            maxOptions={options.limits.options}
            onSave={async (data) => {
              onChange((await api.post<{ data: Course }>(`${base}/items/${item.id}/questions`, data)).data);
              setAdding(false);
            }}
            onCancel={() => setAdding(false)}
          />
        ) : (
          <Button type="button" variant="outline" className="min-h-11" onClick={() => setAdding(true)}>
            Add a question to {item.title}
          </Button>
        ))}
    </section>
  );
}

/** One question with its options. True or false has just the choice of which is right. */
function QuestionForm(props: {
  formName: string;
  initial: QuizQuestion | null;
  maxOptions: number;
  onSave: (data: Record<string, unknown>) => Promise<void>;
  onCancel: () => void;
}) {
  const { initial } = props;
  const action = useCourseAction();
  const [kind, setKind] = useState<QuestionKind>(initial?.kind ?? "one");
  const [opts, setOpts] = useState<OptionDraft[]>(
    initial && initial.kind !== "true_false" ? initial.options.map((o) => ({ text: o.text, is_correct: !!o.is_correct })) : [{ text: "", is_correct: true }, { text: "", is_correct: false }],
  );
  const [truth, setTruth] = useState<"true" | "false">(initial?.kind === "true_false" && initial.options[1]?.is_correct ? "false" : "true");
  const p = `q-${props.formName.replace(/\W+/g, "-").toLowerCase()}`;

  const setOpt = (i: number, next: Partial<OptionDraft>) => setOpts((list) => list.map((o, n) => (n === i ? { ...o, ...next } : kind === "one" && next.is_correct ? { ...o, is_correct: false } : o)));

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const explanation = String(f.get("explanation") ?? "").trim();
    const data: Record<string, unknown> = {
      text: String(f.get("text") ?? "").trim(),
      explanation: explanation === "" ? null : explanation,
      options: kind === "true_false" ? [{ is_correct: truth === "true" }, { is_correct: truth === "false" }] : opts.map((o) => ({ text: o.text.trim(), is_correct: o.is_correct })),
    };
    if (!initial) data.kind = kind;
    void action.run(() => props.onSave(data));
  }

  return (
    <form aria-label={props.formName} onSubmit={submit} className="space-y-3 rounded-lg border bg-muted/30 p-3" noValidate>
      {action.message?.tone === "error" && <FormMessage tone="error">{action.message.text}</FormMessage>}
      {!initial && (
        <Labelled id={`${p}-kind`} label="Type of question" error={action.errors.kind}>
          <select id={`${p}-kind`} value={kind} onChange={(e) => setKind(e.target.value as QuestionKind)} className={input}>
            {(Object.keys(QUESTION_KIND_LABEL) as QuestionKind[]).map((k) => (
              <option key={k} value={k}>
                {QUESTION_KIND_LABEL[k]}
              </option>
            ))}
          </select>
        </Labelled>
      )}
      <Labelled id={`${p}-text`} label="Question" error={action.errors.text}>
        <textarea id={`${p}-text`} name="text" defaultValue={initial?.text ?? ""} maxLength={1000} rows={2} className={area} />
      </Labelled>
      {kind === "true_false" ? (
        <fieldset className="space-y-1">
          <legend className="text-sm font-medium">Which is right?</legend>
          {(["true", "false"] as const).map((v) => (
            <label key={v} className="flex min-h-11 items-center gap-2 text-sm">
              <input type="radio" name={`${p}-truth`} value={v} checked={truth === v} onChange={() => setTruth(v)} className="size-5" />
              {v === "true" ? "True" : "False"}
            </label>
          ))}
        </fieldset>
      ) : (
        <fieldset className="space-y-2">
          <legend className="text-sm font-medium">{kind === "one" ? "Options (mark the one right answer)" : "Options (mark every right answer)"}</legend>
          {opts.map((o, i) => (
            <div key={i} className="flex flex-wrap items-center gap-2 rounded-md border bg-background p-2">
              <Label htmlFor={`${p}-opt-${i}`} className="sr-only">
                Option {i + 1}
              </Label>
              <input id={`${p}-opt-${i}`} value={o.text} onChange={(e) => setOpt(i, { text: e.target.value })} maxLength={300} placeholder={`Option ${i + 1}`} className={`${input} min-w-0 flex-1`} />
              <label className="flex min-h-11 items-center gap-2 text-sm">
                <input
                  type={kind === "one" ? "radio" : "checkbox"}
                  name={`${p}-right`}
                  checked={o.is_correct}
                  aria-label={`Right answer: option ${i + 1}`}
                  onChange={(e) => setOpt(i, { is_correct: kind === "one" ? true : e.target.checked })}
                  className="size-5"
                />
                <span aria-hidden="true">Right answer</span>
              </label>
              {opts.length > 2 && (
                <Button type="button" variant="ghost" className="min-h-11" onClick={() => setOpts((list) => list.filter((_, n) => n !== i))}>
                  Remove option {i + 1}
                </Button>
              )}
            </div>
          ))}
          {opts.length < props.maxOptions && (
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpts((list) => [...list, { text: "", is_correct: false }])}>
              Add an option
            </Button>
          )}
        </fieldset>
      )}
      {action.errors.options && <p className="text-sm text-destructive">{action.errors.options}</p>}
      <Labelled id={`${p}-explanation`} label="Explanation (optional)" hint="Shown to learners once they have passed or used every attempt." error={action.errors.explanation}>
        <textarea id={`${p}-explanation`} name="explanation" defaultValue={initial?.explanation ?? ""} maxLength={1000} rows={2} className={area} />
      </Labelled>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" className="min-h-11" disabled={action.pending}>
          {action.pending ? "Saving…" : initial ? "Save question" : "Add question"}
        </Button>
        <Button type="button" variant="ghost" className="min-h-11" onClick={props.onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
