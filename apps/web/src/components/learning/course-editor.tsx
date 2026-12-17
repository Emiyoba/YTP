"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { CourseLearners } from "@/components/learning/course-learners";
import { CoursePreview } from "@/components/learning/course-preview";
import { CourseReviewPanel, StatusNotice } from "@/components/learning/course-review";
import { CourseStructure } from "@/components/learning/course-structure";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { TabLinks } from "@/components/ui/tab-links";
import { api } from "@/lib/api-client";
import { API_COURSES, ISSUES_LABEL, LEVEL_LABEL, SCAN_LABEL, STATUS_LABEL, type AuthoringOptions, type Course, type HistoryEntry } from "@/lib/courses";
import { precheck } from "@/lib/documents";
import type { CourseLearner } from "@/lib/enrolments";
import { uploadFile } from "@/lib/upload";

export type EditorTab = "page" | "structure" | "instructors" | "rights" | "preview" | "review" | "learners";

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";

/**
 * The course editor (M8.3 §4.4): one shared component for trainers and organisations. Each tab has its own
 * address, so the server page gives the first data (D-166); every save returns the whole course.
 */
export function CourseEditor({
  initial,
  options,
  tab,
  base,
  history = [],
  learners = [],
}: {
  initial: Course;
  options: AuthoringOptions;
  tab: EditorTab;
  base: string;
  history?: HistoryEntry[];
  /** M8.6 (A11): only loaded for the Learners tab. */
  learners?: CourseLearner[];
}) {
  const [course, setCourse] = useState(initial);
  const href = (t: EditorTab) => `${base}/${course.id}${t === "page" ? "" : `?tab=${t}`}`;
  const tabs: { id: EditorTab; label: string }[] = [
    { id: "page", label: "Course page" },
    { id: "structure", label: "Structure" },
    ...(course.is_organisation ? [{ id: "instructors" as const, label: "Instructors" }] : []),
    { id: "rights", label: "Rights" },
    { id: "preview", label: "Preview" },
    { id: "review", label: "Review" },
    { id: "learners", label: "Learners" },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <Badge variant="secondary">{STATUS_LABEL[course.version.status] ?? course.version.status}</Badge>
        <span className="text-muted-foreground">
          Version {course.version.version_no} · {course.provider.public_name}
          {course.published && course.published.version_no !== course.version.version_no && ` · version ${course.published.version_no} is ${course.published.status === "published" ? "published" : "not published"}`}
        </span>
      </div>
      {course.read_only_reason ? <FormMessage tone="info">{course.read_only_reason}</FormMessage> : tab !== "review" && <StatusNotice course={course} href={href("review")} />}
      <TabLinks label="Parts of this course" tabs={tabs.map((t) => ({ href: href(t.id), label: t.label, current: t.id === tab }))} />
      {tab === "page" && <CoursePageForm course={course} options={options} onChange={setCourse} />}
      {tab === "structure" && <CourseStructure course={course} options={options} onChange={setCourse} />}
      {tab === "instructors" && course.is_organisation && <CourseInstructors course={course} onChange={setCourse} />}
      {tab === "rights" && <CourseRights course={course} onChange={setCourse} />}
      {tab === "preview" && <CoursePreview course={course} />}
      {tab === "review" && <CourseReviewPanel course={course} history={history} onChange={setCourse} />}
      {tab === "learners" && <CourseLearners learners={learners} />}
      {tab === "page" && course.can.delete && <DeleteCourse course={course} base={base} />}
    </div>
  );
}

function Labelled({ id, label, hint, error, children }: { id: string; label: string; hint?: ReactNode; error?: string; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      {children}
      {hint && (
        <p id={`${id}-hint`} className="text-xs text-muted-foreground">
          {hint}
        </p>
      )}
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

function CoursePageForm({ course, options, onChange }: { course: Course; options: AuthoringOptions; onChange: (c: Course) => void }) {
  const v = course.version;
  const action = useCourseAction();
  const [language, setLanguage] = useState(v.language);
  const readOnly = !course.editable;
  const categories = options.categories.some((c) => c.id === v.category_id) || !v.category_id ? options.categories : [{ id: v.category_id, name: v.category ?? "" }, ...options.categories];

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => {
      const value = String(f.get(k) ?? "").trim();
      return value === "" ? null : value;
    };
    const hours = text("estimated_hours");
    void action.run(async () => {
      const next = await api.put<{ data: Course }>(`${API_COURSES}/${course.id}/draft`, {
        revision: course.version.revision,
        title: text("title") ?? "",
        summary: text("summary"),
        objectives: String(f.get("objectives") ?? "")
          .split("\n")
          .map((o) => o.trim())
          .filter(Boolean),
        category_id: text("category_id"),
        level: text("level"),
        language: text("language") ?? "en",
        language_other: text("language_other"),
        estimated_hours: hours === null ? null : Number(hours),
        prerequisites: text("prerequisites"),
        issues: text("issues") ?? "none",
        access: course.is_organisation ? (text("access") ?? "open") : "open",
      });
      onChange(next.data);
      return "Course page saved.";
    });
  }

  return (
    <div className="space-y-6">
      <form aria-label="Course page details" onSubmit={submit} className="space-y-4 rounded-xl border bg-card p-4 sm:p-6" noValidate>
        {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
        <fieldset disabled={readOnly || action.pending} className="space-y-4">
          <Labelled id="course-title" label="Course title" hint="5 to 120 characters." error={action.errors.title}>
            <input id="course-title" name="title" defaultValue={v.title} maxLength={120} className={input} />
          </Labelled>
          <Labelled id="course-summary" label="Summary" hint="20 to 300 characters: what the course is and who it is for." error={action.errors.summary}>
            <textarea id="course-summary" name="summary" defaultValue={v.summary ?? ""} maxLength={300} rows={3} className={area} />
          </Labelled>
          <Labelled id="course-objectives" label="What learners will learn" hint="One per line, up to 8 lines of 200 characters." error={action.errors.objectives}>
            <textarea id="course-objectives" name="objectives" defaultValue={v.objectives.join("\n")} rows={4} className={area} />
          </Labelled>
          <div className="grid gap-4 sm:grid-cols-2">
            <Labelled id="course-category" label="Category" error={action.errors.category_id}>
              <select id="course-category" name="category_id" defaultValue={v.category_id ?? ""} className={input}>
                <option value="">Not chosen yet</option>
                {categories.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </Labelled>
            <Labelled id="course-level" label="Level" error={action.errors.level}>
              <select id="course-level" name="level" defaultValue={v.level ?? ""} className={input}>
                <option value="">Not chosen yet</option>
                {options.levels.map((l) => (
                  <option key={l} value={l}>
                    {LEVEL_LABEL[l] ?? l}
                  </option>
                ))}
              </select>
            </Labelled>
            <Labelled id="course-language" label="Language" error={action.errors.language}>
              <select id="course-language" name="language" value={language} onChange={(e) => setLanguage(e.target.value)} className={input}>
                {options.languages.map((l) => (
                  <option key={l.code} value={l.code}>
                    {l.name}
                  </option>
                ))}
              </select>
            </Labelled>
            {language === "other" && (
              <Labelled id="course-language-other" label="Name of the language" error={action.errors.language_other}>
                <input id="course-language-other" name="language_other" defaultValue={v.language_other ?? ""} maxLength={60} className={input} />
              </Labelled>
            )}
            <Labelled id="course-hours" label="Estimated hours" hint="From 0.5 to 200, in half hours." error={action.errors.estimated_hours}>
              <input id="course-hours" name="estimated_hours" type="number" min={0.5} max={200} step={0.5} inputMode="decimal" defaultValue={v.estimated_hours ?? ""} className={input} />
            </Labelled>
          </div>
          <Labelled id="course-prerequisites" label="Before you start (optional)" hint="What learners should know or have first." error={action.errors.prerequisites}>
            <textarea id="course-prerequisites" name="prerequisites" defaultValue={v.prerequisites ?? ""} maxLength={1000} rows={3} className={area} />
          </Labelled>
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">What learners get at the end</legend>
            {(["certificate", "record", "none"] as const).map((k) => {
              const offered = options.issues.includes(k);
              return (
                <label key={k} className="flex min-h-11 items-center gap-2 text-sm">
                  <input type="radio" name="issues" value={k} defaultChecked={v.issues === k} disabled={!offered} className="size-5" />
                  <span className={offered ? undefined : "text-muted-foreground"}>{ISSUES_LABEL[k]}</span>
                </label>
              );
            })}
            <p className="text-sm text-muted-foreground">A certificate of completion goes to learners who pass the final quiz and finish every required item. A record of completion goes to learners who finish every required item. Neither is an accreditation, licence or recognised qualification.</p>
          </fieldset>
          {course.is_organisation && options.access.includes("cohort") ? (
            <fieldset className="space-y-2" aria-describedby={action.errors.access ? "course-access-error" : undefined}>
              <legend className="text-sm font-medium">Who can join</legend>
              {(["open", "cohort"] as const).map((k) => (
                <label key={k} className="flex min-h-11 items-center gap-2 text-sm">
                  <input type="radio" name="access" value={k} defaultChecked={(v.access === "cohort" ? "cohort" : "open") === k} className="size-5" />
                  <span>{k === "open" ? "Open to everyone" : "Only through a cohort"}</span>
                </label>
              ))}
              <p className="text-sm text-muted-foreground">
                &ldquo;Only through a cohort&rdquo; still lists the course in the Learning Centre, but learners join it only when one of your cohorts enrols them.
              </p>
              {action.errors.access && (
                <p id="course-access-error" className="text-sm text-destructive">
                  {action.errors.access}
                </p>
              )}
            </fieldset>
          ) : (
            <p className="text-sm text-muted-foreground">Who can join: every signed-in learner.</p>
          )}
        </fieldset>
        {!readOnly && (
          <Button type="submit" className="min-h-11" disabled={action.pending}>
            {action.pending ? "Saving…" : "Save course page"}
          </Button>
        )}
      </form>
      <CourseImage course={course} onChange={onChange} />
    </div>
  );
}

/** C6: an optional JPG or PNG; a neutral placeholder until the scan clears it. */
function CourseImage({ course, onChange }: { course: Course; onChange: (c: Course) => void }) {
  const action = useCourseAction();
  const image = course.version.image;
  const path = `${API_COURSES}/${course.id}`;

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const file = new FormData(form).get("course-image");
    void action.run(async () => {
      if (!(file instanceof File) || file.size === 0) throw new Error("Choose a JPG or PNG image.");
      const problem = precheck(file);
      if (problem || file.type === "application/pdf") throw new Error(problem ?? "The course image must be a JPG or PNG.");
      const uploaded = await uploadFile<{ data: { document_id: string } }>(`${path}/files`, file);
      onChange((await api.put<{ data: Course }>(`${path}/image`, { document_id: uploaded.data.document_id })).data);
      form.reset();
      return "Image added. It shows once the security check has finished.";
    });
  }

  return (
    <section aria-labelledby="course-image-heading" className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
      <h2 id="course-image-heading" className="font-semibold">
        Course image (optional)
      </h2>
      <p className="text-sm text-muted-foreground">{image ? `${image.name ?? "Image"}: ${SCAN_LABEL[image.scan_status]}.` : "No image. Learners see a plain placeholder."}</p>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {course.editable && (
        <div className="flex flex-wrap items-end gap-3">
          <form aria-label="Upload a course image" onSubmit={submit} className="flex flex-wrap items-end gap-3" noValidate>
            <div className="space-y-1.5">
              <Label htmlFor="course-image">JPG or PNG, 5 MB at most</Label>
              <input id="course-image" name="course-image" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" className="block min-h-11 text-sm" />
            </div>
            <Button type="submit" className="min-h-11" disabled={action.pending}>
              {image ? "Replace the image" : "Upload the image"}
            </Button>
          </form>
          {image && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={action.pending}
              onClick={() => void action.run(async () => onChange((await api.put<{ data: Course }>(`${path}/image`, { document_id: null })).data))}
            >
              Remove the image
            </Button>
          )}
        </div>
      )}
    </section>
  );
}

/** X10: the rights declaration, enforced when the course is sent for review (M8.4). Wording is [Legal]. */
function CourseRights({ course, onChange }: { course: Course; onChange: (c: Course) => void }) {
  const action = useCourseAction();
  const r = course.version.rights;

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const third = String(f.get("third_party_material") ?? "").trim();
    void action.run(async () => {
      onChange(
        (
          await api.put<{ data: Course }>(`${API_COURSES}/${course.id}/rights`, {
            revision: course.version.revision,
            confirmed: f.get("confirmed") === "on",
            third_party_material: third === "" ? null : third,
          })
        ).data,
      );
      return "Rights declaration saved.";
    });
  }

  return (
    <form aria-label="Rights declaration" onSubmit={submit} className="space-y-4 rounded-xl border bg-card p-4 sm:p-6" noValidate>
      <p className="text-sm text-muted-foreground">
        Wording waiting for legal advice. YTP asks for this declaration before a course can be sent for review.
      </p>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      <fieldset disabled={!course.editable || action.pending} className="space-y-4">
        <label className="flex min-h-11 items-start gap-2 text-sm">
          <input type="checkbox" name="confirmed" defaultChecked={r.confirmed} className="mt-0.5 size-5 shrink-0" />
          <span>I confirm that this course&apos;s material is ours, or that we have permission to use it on YTP.</span>
        </label>
        <div className="space-y-1.5">
          <Label htmlFor="third-party">Material from others (optional)</Label>
          <textarea id="third-party" name="third_party_material" defaultValue={r.third_party_material ?? ""} maxLength={2000} rows={4} className={area} aria-describedby="third-party-hint" />
          <p id="third-party-hint" className="text-xs text-muted-foreground">
            Name anything you did not make yourselves, and who allowed you to use it.
          </p>
        </div>
      </fieldset>
      {r.confirmed && r.confirmed_at && <p className="text-sm">Confirmed on {new Date(r.confirmed_at).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" })}.</p>}
      {course.editable && (
        <Button type="submit" className="min-h-11" disabled={action.pending}>
          {action.pending ? "Saving…" : "Save the declaration"}
        </Button>
      )}
    </form>
  );
}

/** C10: managers assign members holding Instructor; each instructor chooses whether their name shows. */
function CourseInstructors({ course, onChange }: { course: Course; onChange: (c: Course) => void }) {
  const action = useCourseAction();
  const me = course.instructors.find((i) => i.is_me && i.assigned);

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const ids = new FormData(e.currentTarget).getAll("member_ids").map(String);
    void action.run(async () => {
      onChange((await api.put<{ data: Course }>(`${API_COURSES}/${course.id}/instructors`, { member_ids: ids })).data);
      return "Instructors saved.";
    });
  }

  return (
    <div className="space-y-6">
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {course.instructors.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
          No member holds the Instructor permission yet. A Learning manager gives it in the organisation&apos;s Learning section.
        </p>
      ) : (
        <form aria-label="Course instructors" onSubmit={submit} className="space-y-3 rounded-xl border bg-card p-4 sm:p-6" noValidate>
          <fieldset disabled={course.access !== "write" || action.pending} className="space-y-1">
            <legend className="mb-2 text-sm font-medium">Members with the Instructor permission</legend>
            {course.instructors.map((i) => (
              <label key={i.member_id} className="flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" name="member_ids" value={i.member_id} defaultChecked={i.assigned} className="size-5" />
                <span>
                  {i.name}
                  {i.assigned && <span className="text-muted-foreground"> · {i.show_name ? "name shown on the course page" : "name not shown"}</span>}
                </span>
              </label>
            ))}
          </fieldset>
          <p className="text-xs text-muted-foreground">Instructors can read this course and, later, see learners&apos; first names and progress. Each instructor decides whether their name is shown.</p>
          {course.access === "write" && (
            <Button type="submit" className="min-h-11" disabled={action.pending}>
              Save instructors
            </Button>
          )}
        </form>
      )}
      {me && (
        <section aria-labelledby="my-name" className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
          <h2 id="my-name" className="font-semibold">
            Your name on the course page
          </h2>
          <p className="text-sm">{me.show_name ? "Your name is shown as an instructor." : "Your name is not shown."}</p>
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={action.pending}
            onClick={() => void action.run(async () => onChange((await api.put<{ data: Course }>(`${API_COURSES}/${course.id}/instructors/me`, { show_name: !me.show_name })).data))}
          >
            {me.show_name ? "Stop showing my name" : "Show my name"}
          </Button>
        </section>
      )}
    </div>
  );
}

/** C8: a course never sent for review can be deleted completely. */
function DeleteCourse({ course, base }: { course: Course; base: string }) {
  const router = useRouter();
  const action = useCourseAction();
  return (
    <section aria-labelledby="delete-course" className="space-y-3 rounded-xl border border-destructive/30 p-4 sm:p-6">
      <h2 id="delete-course" className="font-semibold">
        Delete this course
      </h2>
      <p className="text-sm text-muted-foreground">It has never been sent for review, so it can be deleted with everything in it. This can&apos;t be undone.</p>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      <Button
        type="button"
        variant="outline"
        className="min-h-11 border-red-300 text-red-800 hover:bg-red-50 hover:text-red-900"
        disabled={action.pending}
        onClick={() => {
          if (!window.confirm(`Delete "${course.version.title}" and everything in it?`)) return;
          void action.run(async () => {
            await api.delete(`${API_COURSES}/${course.id}`);
            router.push(base);
          });
        }}
      >
        Delete the course
      </Button>
    </section>
  );
}
