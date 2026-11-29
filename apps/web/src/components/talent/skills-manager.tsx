"use client";

import { useRouter } from "next/navigation";
import { useCallback, useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { ModerationNotice } from "@/components/talent/moderation-notice";
import { VerificationBadge } from "@/components/talent/record-parts";
import { TermCombobox, type TermChoice, type TermOption } from "@/components/talent/term-combobox";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { SkillSearchResult, TalentSkillEntry } from "@/lib/auth/types";
import { experienceBands, experienceLabel, proficiencyLabel, proficiencyLevels } from "@/lib/talent-labels";


type Pending = { skillId: string | null; customName: string | null; name: string; category: string | null };

/**
 * Skills (D-057, D-064, D-069): choose from the IAZ catalogue or add a skill in
 * your own words. Both appear straight away, self-declared, with no approval
 * step. Skills do not change profile completion (D-070).
 */
export function SkillsManager({ initial, limit, topLimit }: { initial: TalentSkillEntry[]; limit: number; topLimit: number }) {
  const router = useRouter();
  const [entries, setEntries] = useState(initial);
  const [pending, setPending] = useState<Pending | null>(null);
  const [editing, setEditing] = useState<TalentSkillEntry | null>(null);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const topCount = entries.filter((e) => e.is_top).length;

  async function reload(text: string) {
    const res = await api.get<{ data: TalentSkillEntry[] }>("/me/talent/skills");
    setEntries(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  const search = useCallback(
    async (query: string): Promise<TermOption[]> => {
      const res = await api.get<{ data: SkillSearchResult[] }>(`/reference/skills?search=${encodeURIComponent(query)}&limit=10`);
      return res.data.map((s) => {
        const added = entries.some((e) => e.skill?.id === s.id);
        return {
          id: s.id,
          label: s.name,
          description: [s.category?.name, s.matched_alias ? `also known as ${s.matched_alias}` : null].filter(Boolean).join(" · "),
          disabled: added,
          note: added ? "Added" : undefined,
        };
      });
    },
    [entries],
  );

  function onPick(choice: TermChoice) {
    setMessage(null);
    setEditing(null);
    setPending(
      choice.kind === "option"
        ? { skillId: choice.option.id, customName: null, name: choice.option.label, category: choice.option.description?.split(" · ")[0] ?? null }
        : { skillId: null, customName: choice.text, name: choice.text, category: null },
    );
  }

  /** Only on the user's request: replace their wording with the catalogue skill (D-064). */
  async function link(entry: TalentSkillEntry, target: { id: string; name: string }) {
    try {
      await api.patch(`/me/talent/skills/${entry.id}`, { skill_id: target.id });
      await reload(`Now using the catalogue skill ${target.name}.`);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    }
  }

  async function remove(entry: TalentSkillEntry) {
    try {
      await api.delete(`/me/talent/skills/${entry.id}`);
      await reload(`${entry.name} removed.`);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">
        Choose skills from the list, or add a skill in your own words if it is not there. Everything you add is shown
        straight away as self-declared; employers make their own assessment. Skills do not change your profile completion.
      </p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {entries.length >= limit ? (
        <FormMessage tone="info">You have added the maximum of {limit} skills. Remove one to add another.</FormMessage>
      ) : pending ? (
        <SkillForm
          key={`${pending.skillId ?? pending.customName}`}
          title={`Add ${pending.name}`}
          subtitle={pending.category ?? undefined}
          topAvailable={topCount < topLimit}
          topLimit={topLimit}
          onCancel={() => setPending(null)}
          submit={(body) => api.post("/me/talent/skills", { skill_id: pending.skillId, custom_name: pending.customName, ...body })}
          onSaved={async () => {
            const name = pending.name;
            setPending(null);
            await reload(`${name} added.`);
          }}
        />
      ) : (
        <TermCombobox
          id="skill-search"
          label="Add a skill"
          hint="Type at least 2 letters. If your skill is not listed, choose “Add … as your own skill”."
          noun="skill"
          search={search}
          onPick={onPick}
        />
      )}

      {entries.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No skills added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Start with the skills you are strongest in. You can mark up to {topLimit} as top skills.</p>
        </div>
      ) : (
        <ul className="space-y-3" aria-label="Your skills">
          {entries.map((entry) =>
            editing?.id === entry.id ? (
              <li key={entry.id}>
                <SkillForm
                  title={`Edit ${entry.name}`}
                  entry={entry}
                  topAvailable={entry.is_top || topCount < topLimit}
                  topLimit={topLimit}
                  onCancel={() => setEditing(null)}
                  submit={(body) => api.patch(`/me/talent/skills/${entry.id}`, body)}
                  onSaved={async () => {
                    setEditing(null);
                    await reload("Skill updated.");
                  }}
                />
              </li>
            ) : (
              <SkillCard
                key={entry.id}
                entry={entry}
                onEdit={() => { setPending(null); setEditing(entry); }}
                onRemove={() => remove(entry)}
                onLink={(t) => link(entry, t)}
                onReviewRequested={(text) => reload(text)}
              />
            ),
          )}
        </ul>
      )}
    </div>
  );
}

function SkillCard({
  entry,
  onEdit,
  onRemove,
  onLink,
  onReviewRequested,
}: {
  entry: TalentSkillEntry;
  onEdit: () => void;
  onRemove: () => void;
  onLink: (target: { id: string; name: string }) => void;
  onReviewRequested: (text: string) => Promise<void> | void;
}) {
  const offer = entry.catalogue_match ?? entry.skill?.replaced_by ?? null;
  const [confirming, setConfirming] = useState(false);
  const details = [proficiencyLabel(entry.proficiency), experienceLabel(entry.experience)].filter(Boolean).join(" · ");

  return (
    <li className="rounded-xl border bg-card p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h3 className="font-semibold">{entry.name}</h3>
          {entry.skill?.category && <p className="text-sm text-muted-foreground">{entry.skill.category.name}</p>}
          <p className="text-sm">{details}</p>
          {entry.skill && !entry.skill.active && (
            <p className="text-sm text-muted-foreground">
              No longer in the catalogue{entry.skill.replaced_by ? `; now listed as ${entry.skill.replaced_by.name}` : ""}. It stays on your profile.
            </p>
          )}
        </div>
        <div className="flex gap-2">
          {entry.is_top && <Badge>Top skill</Badge>}
          <VerificationBadge verification={entry.verification} />
        </div>
      </div>
      {offer && (
        <div className="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-secondary/60 p-3 text-sm">
          <span>
            {entry.catalogue_match ? `This skill is now in the catalogue as ${offer.name}.` : `The catalogue now lists ${offer.name} instead.`} You can keep your
            wording or use the catalogue name.
          </span>
          <Button type="button" size="sm" variant="outline" onClick={() => onLink(offer)} aria-label={`Use ${offer.name} (catalogue skill) instead of ${entry.name}`}>
            Use {offer.name}
          </Button>
        </div>
      )}
      <ModerationNotice kind="skill" entryId={entry.id} entryName={entry.name} moderation={entry.moderation} onRequested={onReviewRequested} />
      <div className="mt-3">
        {confirming ? (
          <div role="group" aria-label={`Confirm removing ${entry.name}`} className="flex flex-wrap items-center gap-2">
            <span className="text-sm">Remove this skill from your profile?</span>
            <Button type="button" size="sm" variant="destructive" onClick={onRemove}>
              Remove
            </Button>
            <Button type="button" size="sm" variant="outline" onClick={() => setConfirming(false)}>
              Cancel
            </Button>
          </div>
        ) : (
          <div className="flex flex-wrap gap-2">
            <Button type="button" size="sm" variant="outline" onClick={onEdit} aria-label={`Edit ${entry.name}`}>
              Edit
            </Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => setConfirming(true)} aria-label={`Remove ${entry.name}`}>
              Remove
            </Button>
          </div>
        )}
      </div>
    </li>
  );
}

function SkillForm({
  title,
  subtitle,
  entry,
  topAvailable,
  topLimit,
  submit,
  onCancel,
  onSaved,
}: {
  title: string;
  subtitle?: string;
  entry?: TalentSkillEntry;
  topAvailable: boolean;
  topLimit: number;
  submit: (body: Record<string, unknown>) => Promise<unknown>;
  onCancel: () => void;
  onSaved: () => Promise<void>;
}) {
  const [proficiency, setProficiency] = useState<string>(entry?.proficiency ?? "");
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const err = (f: string) => errors?.field(f);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body: Record<string, unknown> = {
      proficiency: proficiency || null,
      experience: form.get("experience") || null,
      is_top: form.get("is_top") === "on",
    };
    if (entry?.source === "custom") body.custom_name = form.get("custom_name");
    setSaving(true);
    setErrors(null);
    setMessage(null);
    try {
      await submit(body);
      await onSaved();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setMessage(e.field("limit") ?? e.field("skill_id") ?? e.field("custom_name") ?? e.field("is_top") ?? "Please correct the highlighted fields.");
      } else {
        setMessage(describeError(e));
      }
      setSaving(false);
    }
  }

  return (
    <form aria-label={title} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <div>
        <h3 className="font-semibold text-brand-navy">{title}</h3>
        {subtitle && <p className="text-sm text-muted-foreground">{subtitle}</p>}
      </div>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      {entry?.source === "custom" && (
        <Field id="custom_name" label="Skill name" maxLength={80} defaultValue={entry.custom_name ?? ""} error={err("custom_name")} />
      )}

      <fieldset className="space-y-2" aria-describedby={err("proficiency") ? "proficiency-error" : undefined}>
        <legend className="text-sm font-medium">How well can you do this?</legend>
        <div className="grid gap-2 sm:grid-cols-2">
          {proficiencyLevels.map((p) => (
            <label key={p.value} className="flex min-h-11 items-start gap-2 rounded-lg border p-3 text-sm has-checked:border-primary">
              <input
                type="radio"
                name="proficiency"
                value={p.value}
                checked={proficiency === p.value}
                onChange={() => setProficiency(p.value)}
                className="mt-0.5 size-4 accent-primary"
              />
              <span>
                <span className="font-medium">{p.label}</span>
                <span className="block text-muted-foreground">{p.definition}</span>
              </span>
            </label>
          ))}
        </div>
        {err("proficiency") && (
          <p id="proficiency-error" className="text-sm text-destructive">
            Choose how well you can do this.
          </p>
        )}
      </fieldset>

      <div className="space-y-1.5">
        <label htmlFor="experience" className="text-sm font-medium">
          Experience (optional)
        </label>
        <select id="experience" name="experience" defaultValue={entry?.experience ?? ""} className="block h-11 w-full rounded-md border bg-background px-3 text-sm sm:w-64">
          <option value="">Not specified</option>
          {experienceBands.map((b) => (
            <option key={b.value} value={b.value}>
              {b.label}
            </option>
          ))}
        </select>
      </div>

      <div className="space-y-1">
        <label className="flex min-h-11 items-center gap-2 text-sm">
          <input type="checkbox" name="is_top" defaultChecked={entry?.is_top ?? false} disabled={!topAvailable} className="size-4 accent-primary" aria-describedby="top-hint" />
          Mark as a top skill
        </label>
        <p id="top-hint" className="text-xs text-muted-foreground">
          {topAvailable ? `You can mark up to ${topLimit} top skills.` : `You already have ${topLimit} top skills. Unmark one to choose this one.`}
        </p>
      </div>

      <div className="flex gap-2">
        <Button type="submit" disabled={saving}>
          {saving ? "Saving…" : entry ? "Save changes" : "Save skill"}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
