"use client";

import { useRouter } from "next/navigation";
import { useCallback, useState, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { TermCombobox, type TermChoice, type TermOption } from "@/components/talent/term-combobox";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { Posting, ReferenceOption } from "@/lib/auth/types";
import { EDUCATION_LEVELS, EMPLOYMENT_TYPES, EXPERIENCE_LEVELS, PAY_PERIODS, POSTING_TYPES, WORK_ARRANGEMENTS } from "@/lib/postings";

type Skill = { skill_id: string | null; name: string; custom: boolean };
type Values = Record<
  | "type" | "title" | "description" | "responsibilities" | "requirements" | "education_level" | "experience_level" | "province_id"
  | "town" | "work_arrangement" | "employment_type" | "openings" | "opens_on" | "closing_date" | "pay_min" | "pay_max" | "pay_period"
  | "duration_weeks" | "is_paid" | "supervisor_role" | "learning_objectives" | "counts_as_attachment",
  string
>;

const MAX_QUESTIONS = 5;
const MAX_SKILLS = 15;
const control = "min-h-11 w-full rounded-md border bg-background px-2 text-sm";
const area = "w-full rounded-md border bg-background p-2 text-sm";
const bool = (v: boolean | null | undefined) => (v === true ? "yes" : v === false ? "no" : "");

function initial(p?: Posting): Values {
  return {
    type: p?.type ?? "job",
    title: p?.title ?? "",
    description: p?.description ?? "",
    responsibilities: p?.responsibilities ?? "",
    requirements: p?.requirements ?? "",
    education_level: p?.education_level ?? "",
    experience_level: p?.experience_level ?? "",
    province_id: p?.province?.id ?? "",
    town: p?.town ?? "",
    work_arrangement: p?.work_arrangement ?? "",
    employment_type: p?.employment_type ?? "",
    openings: p?.openings?.toString() ?? "",
    opens_on: p?.opens_on ?? "",
    closing_date: p?.closing_date ?? "",
    pay_min: p?.pay_min?.toString() ?? "",
    pay_max: p?.pay_max?.toString() ?? "",
    pay_period: p?.pay_period ?? "",
    duration_weeks: p?.duration_weeks?.toString() ?? "",
    is_paid: bool(p?.is_paid),
    supervisor_role: p?.supervisor_role ?? "",
    learning_objectives: p?.learning_objectives ?? "",
    counts_as_attachment: bool(p?.counts_as_attachment),
  };
}

/**
 * Creates or edits a posting (M3.3, D-105). A draft can be saved incomplete; publishing checks that
 * everything needed is there. After publication the type is fixed and changes to the terms (pay,
 * location, arrangement, closing date) are recorded and shown. All text is plain text.
 */
export function PostingForm({ organisationId, posting, provinces }: { organisationId: string; posting?: Posting; provinces: ReferenceOption[] }) {
  const router = useRouter();
  const [values, setValues] = useState<Values>(() => initial(posting));
  const [questions, setQuestions] = useState<string[]>(posting?.questions ?? []);
  const [skills, setSkills] = useState<Skill[]>(posting?.skills ?? []);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const published = posting !== undefined && posting.status !== "draft";
  const internship = values.type === "internship";
  const set = (key: keyof Values) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) =>
    setValues((v) => ({ ...v, [key]: e.target.value }));

  const search = useCallback(async (query: string): Promise<TermOption[]> => {
    const res = await api.get<{ data: { id: string; name: string; category?: { name: string } | null }[] }>(
      `/reference/skills?search=${encodeURIComponent(query)}&limit=10`,
    );
    return res.data.map((s) => ({ id: s.id, label: s.name, description: s.category?.name }));
  }, []);

  function pick(choice: TermChoice) {
    setSkills((current) => {
      if (current.length >= MAX_SKILLS) return current;
      const next: Skill =
        choice.kind === "option"
          ? { skill_id: choice.option.id, name: choice.option.label, custom: false }
          : { skill_id: null, name: choice.text, custom: true };
      const duplicate = current.some((s) => (next.skill_id ? s.skill_id === next.skill_id : s.custom && s.name.toLowerCase() === next.name.toLowerCase()));
      return duplicate ? current : [...current, next];
    });
  }

  function body() {
    const text = (v: string) => (v.trim() === "" ? null : v);
    const num = (v: string) => (v.trim() === "" ? null : Number(v));
    const yesNo = (v: string) => (v === "yes" ? true : v === "no" ? false : null);
    return {
      type: values.type,
      title: values.title,
      description: text(values.description),
      responsibilities: text(values.responsibilities),
      requirements: text(values.requirements),
      education_level: text(values.education_level),
      experience_level: text(values.experience_level),
      province_id: text(values.province_id),
      town: text(values.town),
      work_arrangement: text(values.work_arrangement),
      employment_type: text(values.employment_type),
      openings: num(values.openings),
      opens_on: text(values.opens_on),
      closing_date: text(values.closing_date),
      pay_min: num(values.pay_min),
      pay_max: num(values.pay_max),
      pay_period: text(values.pay_period),
      duration_weeks: internship ? num(values.duration_weeks) : null,
      is_paid: internship ? yesNo(values.is_paid) : null,
      supervisor_role: internship ? text(values.supervisor_role) : null,
      learning_objectives: internship ? text(values.learning_objectives) : null,
      counts_as_attachment: internship ? yesNo(values.counts_as_attachment) : null,
      questions: questions.map((q) => q.trim()).filter(Boolean),
      skills: skills.map((s) => (s.skill_id ? { skill_id: s.skill_id } : { custom_name: s.name })),
    };
  }

  async function save() {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      if (posting) {
        await api.patch(`/employer/organisations/${organisationId}/postings/${posting.id}`, body());
        setMessage({ tone: "success", text: published ? "Changes saved." : "Draft saved." });
        router.refresh();
      } else {
        const res = await api.post<{ data: Posting }>(`/employer/organisations/${organisationId}/postings`, body());
        router.push(`/app/employer/organisations/${organisationId}/postings/${res.data.id}`);
      }
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        const found: Record<string, string> = {};
        for (const [key, list] of Object.entries(e.errors)) found[key.replace(/^closes_at$/, "closing_date")] = list[0];
        setErrors(found);
        setMessage({ tone: "error", text: found.limit ?? "Some details need attention. Check the highlighted fields." });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
    } finally {
      setBusy(false);
    }
  }

  const describe = (key: string) => (errors[key] ? { "aria-invalid": true as const, "aria-describedby": `${key}-error` } : {});
  const err = (key: string) =>
    errors[key] && (
      <p id={`${key}-error`} className="text-sm text-destructive">
        {errors[key]}
      </p>
    );
  const row = (id: keyof Values, label: string, input: ReactNode, hint?: string) => (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      {input}
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
      {err(id)}
    </div>
  );
  const choose = (id: keyof Values, options: { value: string; label: string }[], placeholder = "Not specified", disabled = false) => (
    <select id={id} value={values[id]} onChange={set(id)} className={control} disabled={disabled} {...describe(id)}>
      <option value="">{placeholder}</option>
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  );
  const text = (id: keyof Values, rows: number, maxLength: number) => (
    <textarea id={id} value={values[id]} onChange={set(id)} rows={rows} maxLength={maxLength} className={area} {...describe(id)} />
  );
  const input = (id: keyof Values, props: React.ComponentProps<typeof Input> = {}) => (
    <Input id={id} value={values[id]} onChange={set(id)} className="min-h-11" {...describe(id)} {...props} />
  );

  return (
    <form
      aria-label={posting ? "Posting details" : "Create a posting"}
      noValidate
      className="space-y-6"
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
    >
      <div role="status" aria-live="polite" aria-label="Posting form status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      <fieldset className="space-y-4 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">The opportunity</legend>
        {row("type", "Type", choose("type", POSTING_TYPES, "Choose a type", published), published ? "The type cannot change after publication." : undefined)}
        {row("title", "Title", input("title", { maxLength: 120, required: true }))}
        {row("description", "Description", text("description", 6, 8000), "What the organisation does and what this role is about.")}
        {row("responsibilities", "Responsibilities", text("responsibilities", 4, 4000))}
        {row("requirements", "Requirements", text("requirements", 4, 4000))}
        <div className="grid gap-4 sm:grid-cols-2">
          {row("education_level", "Qualification (optional)", choose("education_level", EDUCATION_LEVELS))}
          {row("experience_level", "Experience level", choose("experience_level", EXPERIENCE_LEVELS))}
        </div>
      </fieldset>

      <fieldset className="space-y-3 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Skills</legend>
        {skills.length > 0 && (
          <ul aria-label="Skills asked for" className="flex flex-wrap gap-2">
            {skills.map((s) => (
              <li key={s.skill_id ?? `custom-${s.name}`} className="flex items-center gap-1 rounded-full border py-1 pr-1 pl-3 text-sm">
                {s.name}
                {s.custom && <span className="text-xs text-muted-foreground">(own wording)</span>}
                <Button
                  type="button"
                  variant="ghost"
                  className="min-h-11 min-w-11"
                  onClick={() => setSkills((list) => list.filter((x) => x !== s))}
                  aria-label={`Remove ${s.name}`}
                >
                  ×
                </Button>
              </li>
            ))}
          </ul>
        )}
        {skills.length < MAX_SKILLS ? (
          <TermCombobox id="posting-skill" label="Add a skill" hint="Type at least 2 letters. Use your own wording if a skill is not listed." noun="skill" search={search} onPick={pick} />
        ) : (
          <p className="text-sm">You have listed the most skills possible ({MAX_SKILLS}).</p>
        )}
        {err("skills")}
      </fieldset>

      <fieldset className="space-y-4 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Where and how</legend>
        <div className="grid gap-4 sm:grid-cols-2">
          {row("work_arrangement", "Work arrangement", choose("work_arrangement", WORK_ARRANGEMENTS))}
          {row("employment_type", "Employment type", choose("employment_type", EMPLOYMENT_TYPES))}
          {row("province_id", values.work_arrangement === "remote" ? "Province (optional)" : "Province", choose("province_id", provinces.map((p) => ({ value: p.id, label: p.name }))))}
          {row("town", "Town or city (optional)", input("town", { maxLength: 100 }))}
          {row("openings", "Number of openings", input("openings", { type: "number", min: 1, max: 100, inputMode: "numeric" }))}
        </div>
      </fieldset>

      <fieldset className="space-y-4 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Dates</legend>
        <div className="grid gap-4 sm:grid-cols-2">
          {row("opens_on", "Opening date (optional)", input("opens_on", { type: "date" }), "Defaults to the day you publish.")}
          {row("closing_date", "Closing date", input("closing_date", { type: "date" }), "Applications close at the end of this day (Lusaka time), at most 180 days ahead.")}
        </div>
      </fieldset>

      {internship && (
        <fieldset className="space-y-4 rounded-xl border bg-card p-5">
          <legend className="px-1 font-semibold text-brand-navy">Internship details</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            {row("duration_weeks", "Duration in weeks", input("duration_weeks", { type: "number", min: 1, max: 104, inputMode: "numeric" }))}
            {row(
              "is_paid",
              "Paid or unpaid",
              choose("is_paid", [
                { value: "yes", label: "Paid (give the stipend below)" },
                { value: "no", label: "Unpaid" },
              ], "Choose one"),
              "This is shown prominently to applicants.",
            )}
            {row("supervisor_role", "Supervisor (role)", input("supervisor_role", { maxLength: 150 }), "For example: Site engineer.")}
            {row(
              "counts_as_attachment",
              "Counts as an attachment for studies",
              choose("counts_as_attachment", [
                { value: "yes", label: "Yes" },
                { value: "no", label: "No" },
              ], "Choose one"),
            )}
          </div>
          {row("learning_objectives", "Learning objectives", text("learning_objectives", 4, 3000))}
        </fieldset>
      )}

      <fieldset className="space-y-4 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">{internship ? "Stipend" : "Pay (optional)"}</legend>
        <div className="grid gap-4 sm:grid-cols-3">
          {row("pay_min", internship ? "Amount in ZMW" : "From (ZMW)", input("pay_min", { type: "number", min: 1, inputMode: "numeric", disabled: internship && values.is_paid === "no" }))}
          {row("pay_max", "Up to (ZMW, optional)", input("pay_max", { type: "number", min: 1, inputMode: "numeric", disabled: internship && values.is_paid === "no" }))}
          {row("pay_period", "Period", choose("pay_period", PAY_PERIODS, "Choose a period", internship && values.is_paid === "no"))}
        </div>
      </fieldset>

      <fieldset className="space-y-3 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Questions for applicants (optional)</legend>
        <p className="text-sm text-muted-foreground">Up to {MAX_QUESTIONS} short questions applicants answer when they apply.</p>
        {questions.map((q, i) => (
          <div key={i} className="flex items-end gap-2">
            <div className="flex-1 space-y-1.5">
              <Label htmlFor={`question-${i}`}>Question {i + 1}</Label>
              <Input
                id={`question-${i}`}
                value={q}
                maxLength={200}
                className="min-h-11"
                onChange={(e) => setQuestions((list) => list.map((x, j) => (j === i ? e.target.value : x)))}
              />
              {errors[`questions.${i}`] && <p className="text-sm text-destructive">{errors[`questions.${i}`]}</p>}
            </div>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setQuestions((list) => list.filter((_, j) => j !== i))}>
              Remove<span className="sr-only"> question {i + 1}</span>
            </Button>
          </div>
        ))}
        {questions.length < MAX_QUESTIONS && (
          <Button type="button" variant="outline" className="min-h-11" onClick={() => setQuestions((list) => [...list, ""])}>
            Add a question
          </Button>
        )}
      </fieldset>

      <p className="text-xs text-muted-foreground">Write in plain text. Never ask applicants for money; postings that do are removed.</p>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Saving…" : posting ? (published ? "Save changes" : "Save draft") : "Create draft"}
      </Button>
    </form>
  );
}
