"use client";

import { useRouter } from "next/navigation";
import { useCallback, useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { TermCombobox, type TermOption } from "@/components/talent/term-combobox";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CatalogueCategory, CatalogueSkill, CatalogueTermRow, ReferenceOption } from "@/lib/auth/types";
import { statusLabels } from "@/lib/talent-labels";

/**
 * IAZ catalogue administration (D-056, D-064, D-071). Catalogue data and
 * anonymous term counts only: these screens never show a user or a profile,
 * and no action here changes anyone's profile entries.
 */

type Message = { tone: "success" | "error"; text: string } | null;

function firstError(e: unknown, fields: string[]): string {
  if (e instanceof ApiError && e.status === 422) return fields.map((f) => e.field(f)).find(Boolean) ?? e.message;
  return describeError(e);
}

/** Search active catalogue skills (admin endpoint), for replacements and aliases. */
function useActiveSkillSearch(excludeId?: string) {
  return useCallback(
    async (query: string): Promise<TermOption[]> => {
      const res = await api.get<{ data: CatalogueSkill[] }>(`/admin/skills?status=active&search=${encodeURIComponent(query)}`);
      return res.data.filter((s) => s.id !== excludeId).slice(0, 10).map((s) => ({ id: s.id, label: s.name, description: s.category?.name }));
    },
    [excludeId],
  );
}

function CategorySelect({ id, categories, defaultValue }: { id: string; categories: CatalogueCategory[]; defaultValue?: string }) {
  return (
    <div className="space-y-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        Category
      </label>
      <select id={id} name="skill_category_id" defaultValue={defaultValue ?? ""} required className="block h-11 w-full rounded-md border bg-background px-3 text-sm">
        <option value="" disabled>
          Choose a category
        </option>
        {categories
          .filter((c) => c.status === "active" || c.id === defaultValue)
          .map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
      </select>
    </div>
  );
}

function TypeRadios({ name = "skill_type", defaultValue = "technical" }: { name?: string; defaultValue?: string }) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">Type</legend>
      <div className="flex flex-wrap gap-2">
        {[
          { value: "technical", label: "Technical" },
          { value: "transferable", label: "Transferable" },
        ].map((t) => (
          <label key={t.value} className="flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm has-checked:border-primary">
            <input type="radio" name={name} value={t.value} defaultChecked={defaultValue === t.value} className="size-4 accent-primary" />
            {t.label}
          </label>
        ))}
      </div>
    </fieldset>
  );
}

export function NewSkillForm({ categories }: { categories: CatalogueCategory[] }) {
  const router = useRouter();
  const [message, setMessage] = useState<Message>(null);
  const [saving, setSaving] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setSaving(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: CatalogueSkill }>("/admin/skills", {
        name: form.get("name"),
        skill_category_id: form.get("skill_category_id"),
        skill_type: form.get("skill_type"),
        description: form.get("description") || null,
      });
      router.push(`/app/admin/skills/${res.data.id}`);
    } catch (e) {
      setMessage({ tone: "error", text: firstError(e, ["name", "skill_category_id", "skill_type", "description"]) });
      setSaving(false);
    }
  }

  return (
    <form aria-label="Add a skill to the catalogue" onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h2 className="font-semibold text-brand-navy">Add a skill to the catalogue</h2>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <Field id="new-skill-name" name="name" label="Skill name" maxLength={80} />
      <CategorySelect id="new-skill-category" categories={categories} />
      <TypeRadios />
      <Field id="new-skill-description" name="description" label="Description (optional)" maxLength={300} />
      <Button type="submit" disabled={saving}>
        {saving ? "Adding…" : "Add skill"}
      </Button>
    </form>
  );
}

export function SkillEditor({ skill, categories }: { skill: CatalogueSkill; categories: CatalogueCategory[] }) {
  const router = useRouter();
  const [current, setCurrent] = useState(skill);
  const [status, setStatus] = useState(skill.status);
  const [replacement, setReplacement] = useState<{ id: string; name: string } | null>(skill.replaced_by);
  const [message, setMessage] = useState<Message>(null);
  const [saving, setSaving] = useState(false);
  const searchSkills = useActiveSkillSearch(skill.id);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setSaving(true);
    setMessage(null);
    try {
      const res = await api.patch<{ data: CatalogueSkill }>(`/admin/skills/${current.id}`, {
        name: form.get("name"),
        skill_category_id: form.get("skill_category_id"),
        skill_type: form.get("skill_type"),
        description: form.get("description") || null,
        status,
        replaced_by_skill_id: status === "retired" ? (replacement?.id ?? null) : null,
      });
      setCurrent(res.data);
      setReplacement(res.data.replaced_by);
      setMessage({ tone: "success", text: "Skill saved. Profiles that use it keep their entries." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: firstError(e, ["name", "skill_category_id", "skill_type", "description", "status", "replaced_by_skill_id"]) });
    } finally {
      setSaving(false);
    }
  }

  async function addAlias(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const formEl = event.currentTarget;
    const alias = new FormData(formEl).get("alias");
    setMessage(null);
    try {
      const res = await api.post<{ data: CatalogueSkill }>(`/admin/skills/${current.id}/aliases`, { alias });
      setCurrent(res.data);
      formEl.reset();
      setMessage({ tone: "success", text: "Alias added." });
    } catch (e) {
      setMessage({ tone: "error", text: firstError(e, ["alias"]) });
    }
  }

  async function removeAlias(aliasId: string, alias: string) {
    setMessage(null);
    try {
      await api.delete(`/admin/skills/${current.id}/aliases/${aliasId}`);
      setCurrent({ ...current, aliases: current.aliases.filter((a) => a.id !== aliasId) });
      setMessage({ tone: "success", text: `Alias “${alias}” removed.` });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    }
  }

  return (
    <div className="space-y-6">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <form aria-label="Edit skill" onSubmit={save} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-semibold text-brand-navy">Details</h2>
          <span className="text-xs text-muted-foreground">Identifier: {current.slug} (never changes)</span>
        </div>
        <Field id="skill-name" name="name" label="Skill name" maxLength={80} defaultValue={current.name} />
        <CategorySelect id="skill-category" categories={categories} defaultValue={current.category?.id} />
        <TypeRadios defaultValue={current.type} />
        <Field id="skill-description" name="description" label="Description (optional)" maxLength={300} defaultValue={current.description ?? ""} />

        <fieldset className="space-y-2">
          <legend className="text-sm font-medium">Status</legend>
          <div className="flex flex-wrap gap-2">
            {(["active", "inactive", "retired"] as const).map((s) => (
              <label key={s} className="flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm has-checked:border-primary">
                <input type="radio" name="status" value={s} checked={status === s} onChange={() => setStatus(s)} className="size-4 accent-primary" />
                {statusLabels[s]}
              </label>
            ))}
          </div>
          <p className="text-xs text-muted-foreground">
            Only active skills can be newly chosen. People who already have an inactive or retired skill keep it.
          </p>
        </fieldset>

        {status === "retired" && (
          <div className="space-y-2 rounded-lg border border-dashed p-3">
            <p className="text-sm">
              Replacement (optional): use this when the skill duplicates another. People are <strong>offered</strong> the replacement; their
              entries are never changed for them.
            </p>
            {replacement ? (
              <div className="flex flex-wrap items-center gap-2 text-sm">
                <span>
                  Replaced by <strong>{replacement.name}</strong>
                </span>
                <Button type="button" size="sm" variant="outline" onClick={() => setReplacement(null)}>
                  Clear replacement
                </Button>
              </div>
            ) : (
              <TermCombobox
                id="replacement-search"
                label="Replacement skill"
                noun="skill"
                allowCustom={false}
                search={searchSkills}
                onPick={(c) => c.kind === "option" && setReplacement({ id: c.option.id, name: c.option.label })}
              />
            )}
          </div>
        )}

        <Button type="submit" disabled={saving}>
          {saving ? "Saving…" : "Save skill"}
        </Button>
      </form>

      <section aria-labelledby="aliases-heading" className="space-y-3 rounded-xl border bg-card p-5">
        <h2 id="aliases-heading" className="font-semibold text-brand-navy">
          Aliases
        </h2>
        <p className="text-sm text-muted-foreground">Other names people use for this skill. Each name can belong to only one skill.</p>
        {current.aliases.length === 0 ? (
          <p className="text-sm">No aliases yet.</p>
        ) : (
          <ul className="flex flex-wrap gap-2" aria-label="Aliases">
            {current.aliases.map((a) => (
              <li key={a.id} className="flex items-center gap-1 rounded-full border py-1 pr-1 pl-3 text-sm">
                {a.alias}
                <Button type="button" size="sm" variant="ghost" onClick={() => removeAlias(a.id, a.alias)} aria-label={`Remove alias ${a.alias}`}>
                  Remove
                </Button>
              </li>
            ))}
          </ul>
        )}
        <form aria-label="Add an alias" onSubmit={addAlias} className="flex flex-wrap items-end gap-2" noValidate>
          <div className="min-w-56 flex-1">
            <Field id="alias" label="New alias" maxLength={80} />
          </div>
          <Button type="submit" variant="outline">
            Add alias
          </Button>
        </form>
      </section>
    </div>
  );
}

export function CategoryManager({ categories }: { categories: CatalogueCategory[] }) {
  const router = useRouter();
  const [editing, setEditing] = useState<string | null>(null);
  const [message, setMessage] = useState<Message>(null);

  async function submit(event: FormEvent<HTMLFormElement>, category: CatalogueCategory | null) {
    event.preventDefault();
    const formEl = event.currentTarget;
    const form = new FormData(formEl);
    setMessage(null);
    try {
      if (category) {
        await api.patch(`/admin/skill-categories/${category.id}`, { name: form.get("name"), description: form.get("description"), status: form.get("status") });
        setEditing(null);
        setMessage({ tone: "success", text: "Category saved." });
      } else {
        await api.post("/admin/skill-categories", { name: form.get("name"), description: form.get("description") });
        formEl.reset();
        setMessage({ tone: "success", text: "Category added." });
      }
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: firstError(e, ["name", "description", "status"]) });
    }
  }

  return (
    <div className="space-y-6">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <ul className="space-y-3" aria-label="Skill categories">
        {categories.map((c) => (
          <li key={c.id} className="rounded-xl border bg-card p-4">
            {editing === c.id ? (
              <form aria-label={`Edit ${c.name}`} onSubmit={(e) => submit(e, c)} className="space-y-3" noValidate>
                <Field id={`cat-name-${c.id}`} name="name" label="Name" maxLength={80} defaultValue={c.name} />
                <Field id={`cat-desc-${c.id}`} name="description" label="Definition" maxLength={300} defaultValue={c.description} />
                <div className="space-y-1.5">
                  <label htmlFor={`cat-status-${c.id}`} className="text-sm font-medium">
                    Status
                  </label>
                  <select id={`cat-status-${c.id}`} name="status" defaultValue={c.status} className="block h-11 rounded-md border bg-background px-3 text-sm">
                    {Object.entries(statusLabels).map(([v, l]) => (
                      <option key={v} value={v}>
                        {l}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="flex gap-2">
                  <Button type="submit">Save category</Button>
                  <Button type="button" variant="outline" onClick={() => setEditing(null)}>
                    Cancel
                  </Button>
                </div>
              </form>
            ) : (
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <h3 className="font-semibold">{c.name}</h3>
                  <p className="text-sm text-muted-foreground">{c.description}</p>
                  <p className="mt-1 text-xs">{c.skill_count ?? 0} skills</p>
                </div>
                <div className="flex items-center gap-2">
                  {c.status !== "active" && <Badge variant="outline">{statusLabels[c.status]}</Badge>}
                  <Button type="button" size="sm" variant="outline" onClick={() => setEditing(c.id)} aria-label={`Edit ${c.name}`}>
                    Edit
                  </Button>
                </div>
              </div>
            )}
          </li>
        ))}
      </ul>
      <form aria-label="Add a category" onSubmit={(e) => submit(e, null)} className="space-y-3 rounded-xl border bg-card p-5" noValidate>
        <h2 className="font-semibold text-brand-navy">Add a category</h2>
        <Field id="new-cat-name" name="name" label="Name" maxLength={80} />
        <Field id="new-cat-desc" name="description" label="Definition" maxLength={300} />
        <Button type="submit">Add category</Button>
      </form>
    </div>
  );
}

/** One anonymous custom term: never shows who uses it. */
export function TermReview({
  kind,
  rows,
  threshold,
  categories,
  languages,
}: {
  kind: "skill" | "language";
  rows: CatalogueTermRow[];
  threshold: number;
  categories: CatalogueCategory[];
  languages: ReferenceOption[];
}) {
  const router = useRouter();
  const [open, setOpen] = useState<{ key: string; action: "add" | "alias" | "dismiss" } | null>(null);
  const [aliasTarget, setAliasTarget] = useState<{ id: string; name: string } | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const searchSkills = useActiveSkillSearch();

  async function decide(termKey: string, action: string, body: Record<string, unknown>, done: string) {
    setMessage(null);
    try {
      await api.post(`/admin/catalogue-terms/${kind}/${action}`, { term_key: termKey, ...body });
      setOpen(null);
      setAliasTarget(null);
      setMessage({ tone: "success", text: `${done} No one's profile was changed; people who use this term will be offered the catalogue entry.` });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: firstError(e, ["term_key", "name", "skill_category_id", "skill_type", "skill_id", "language_id", "note", "action"]) });
    }
  }

  if (rows.length === 0) {
    return (
      <div className="space-y-4">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">Nothing to review here</p>
          <p className="mt-1 text-sm text-muted-foreground">Terms appear once at least {threshold} people use the same wording.</p>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <ul className="space-y-3" aria-label="Custom terms">
        {rows.map((row) => {
          const label = `“${row.sample}”`;
          const isOpen = (a: string) => open?.key === row.term_key && open.action === a;
          return (
            <li key={row.term_key} className="space-y-3 rounded-xl border bg-card p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <h3 className="font-semibold">{label}</h3>
                  <p className="text-sm text-muted-foreground">
                    {row.users !== null ? `Used by ${row.users} people` : `Used by fewer than ${threshold} people now`}
                    {row.result ? ` · ${row.status === "added" ? "Added as" : "Linked to"} ${row.result}` : ""}
                    {row.note ? ` · Note: ${row.note}` : ""}
                  </p>
                </div>
                {row.status !== "open" && <Badge variant="outline">{row.status === "added" ? "Added" : row.status === "aliased" ? "Linked" : "Dismissed"}</Badge>}
              </div>

              {row.status === "open" && !open?.key && (
                <div className="flex flex-wrap gap-2">
                  {kind === "skill" && (
                    <Button type="button" size="sm" onClick={() => setOpen({ key: row.term_key, action: "add" })} aria-label={`Add as a new skill: ${label}`}>
                      Add as a new skill
                    </Button>
                  )}
                  <Button type="button" size="sm" variant="outline" onClick={() => setOpen({ key: row.term_key, action: "alias" })} aria-label={`Link to an existing ${kind}: ${label}`}>
                    Link to an existing {kind}
                  </Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setOpen({ key: row.term_key, action: "dismiss" })} aria-label={`Dismiss: ${label}`}>
                    Dismiss
                  </Button>
                </div>
              )}
              {row.status === "dismissed" && (
                <Button type="button" size="sm" variant="outline" onClick={() => decide(row.term_key, "reopen", {}, "Term reopened.")} aria-label={`Reopen: ${label}`}>
                  Reopen
                </Button>
              )}

              {isOpen("add") && (
                <form
                  aria-label={`Add ${label} as a new skill`}
                  className="space-y-3 border-t pt-3"
                  noValidate
                  onSubmit={(e) => {
                    e.preventDefault();
                    const f = new FormData(e.currentTarget);
                    void decide(row.term_key, "add", { name: f.get("name"), skill_category_id: f.get("skill_category_id"), skill_type: f.get("skill_type"), description: f.get("description") || null }, "Skill added.");
                  }}
                >
                  <Field id={`term-name-${row.term_key}`} name="name" label="Standard name" maxLength={80} defaultValue={row.sample} hint="The wording people typed is kept as an alias." />
                  <CategorySelect id={`term-cat-${row.term_key}`} categories={categories} />
                  <TypeRadios name="skill_type" />
                  <Field id={`term-desc-${row.term_key}`} name="description" label="Description (optional)" maxLength={300} />
                  <div className="flex gap-2">
                    <Button type="submit">Add skill</Button>
                    <Button type="button" variant="outline" onClick={() => setOpen(null)}>
                      Cancel
                    </Button>
                  </div>
                </form>
              )}

              {isOpen("alias") && (
                <div className="space-y-3 border-t pt-3">
                  {kind === "skill" ? (
                    aliasTarget ? (
                      <p className="text-sm">
                        Link {label} to <strong>{aliasTarget.name}</strong> as an alias.
                      </p>
                    ) : (
                      <TermCombobox
                        id={`alias-search-${row.term_key}`}
                        label="Existing skill"
                        noun="skill"
                        allowCustom={false}
                        search={searchSkills}
                        onPick={(c) => c.kind === "option" && setAliasTarget({ id: c.option.id, name: c.option.label })}
                      />
                    )
                  ) : (
                    <div className="space-y-1.5">
                      <label htmlFor={`lang-${row.term_key}`} className="text-sm font-medium">
                        Listed language
                      </label>
                      <select
                        id={`lang-${row.term_key}`}
                        defaultValue=""
                        onChange={(e) => setAliasTarget(languages.filter((l) => l.id === e.target.value).map((l) => ({ id: l.id, name: l.name }))[0] ?? null)}
                        className="block h-11 rounded-md border bg-background px-3 text-sm"
                      >
                        <option value="" disabled>
                          Choose a language
                        </option>
                        {languages.map((l) => (
                          <option key={l.id} value={l.id}>
                            {l.name}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                  <div className="flex gap-2">
                    <Button
                      type="button"
                      disabled={!aliasTarget}
                      onClick={() =>
                        aliasTarget &&
                        decide(row.term_key, "alias", kind === "skill" ? { skill_id: aliasTarget.id } : { language_id: aliasTarget.id }, `Linked to ${aliasTarget.name}.`)
                      }
                    >
                      Confirm link
                    </Button>
                    <Button type="button" variant="outline" onClick={() => { setOpen(null); setAliasTarget(null); }}>
                      Cancel
                    </Button>
                  </div>
                </div>
              )}

              {isOpen("dismiss") && (
                <form
                  aria-label={`Dismiss ${label}`}
                  className="space-y-3 border-t pt-3"
                  noValidate
                  onSubmit={(e) => {
                    e.preventDefault();
                    void decide(row.term_key, "dismiss", { note: new FormData(e.currentTarget).get("note") || null }, "Term dismissed.");
                  }}
                >
                  <Field id={`term-note-${row.term_key}`} name="note" label="Internal note (optional)" maxLength={500} hint="Dismissing changes nothing on anyone's profile." />
                  <div className="flex gap-2">
                    <Button type="submit" variant="destructive">
                      Dismiss term
                    </Button>
                    <Button type="button" variant="outline" onClick={() => setOpen(null)}>
                      Cancel
                    </Button>
                  </div>
                </form>
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
