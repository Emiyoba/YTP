"use client";

import { useRouter } from "next/navigation";
import { useCallback, useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { ModerationNotice } from "@/components/talent/moderation-notice";
import { RecordActions, VerificationBadge, moved } from "@/components/talent/record-parts";
import { TermCombobox, type TermChoice, type TermOption } from "@/components/talent/term-combobox";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ReferenceOption, TalentLanguageEntry } from "@/lib/auth/types";
import { describeLanguage, languageLevels, writtenLevels } from "@/lib/talent-labels";

type Mode = "spoken" | "signed";

type Pending = { languageId: string | null; customName: string | null; name: string };

/**
 * Languages (D-058, D-065, D-069): choose from the list or add a language in
 * your own words, usable straight away. Spoken or signed; any number of first
 * languages; up to `limit` in total. Languages do not change completion (D-070).
 */
export function LanguagesManager({ initial, languages, limit }: { initial: TalentLanguageEntry[]; languages: ReferenceOption[]; limit: number }) {
  const router = useRouter();
  const [entries, setEntries] = useState(initial);
  const [pending, setPending] = useState<Pending | null>(null);
  const [editing, setEditing] = useState<TalentLanguageEntry | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: TalentLanguageEntry[] }>("/me/talent/languages");
    setEntries(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  const search = useCallback(
    async (query: string): Promise<TermOption[]> => {
      const q = query.toLowerCase();
      return languages
        .filter((l) => [l.name, ...(l.alternative_names ?? [])].some((n) => n.toLowerCase().includes(q)))
        .map((l) => {
          const added = entries.some((e) => e.language?.id === l.id);
          return {
            id: l.id,
            label: l.name,
            description: l.alternative_names?.length ? `Also known as ${l.alternative_names.join(", ")}` : undefined,
            disabled: added,
            note: added ? "Added" : undefined,
          };
        });
    },
    [languages, entries],
  );

  function onPick(choice: TermChoice) {
    setMessage(null);
    setEditing(null);
    setPending(
      choice.kind === "option"
        ? { languageId: choice.option.id, customName: null, name: choice.option.label }
        : { languageId: null, customName: choice.text, name: choice.text },
    );
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: TalentLanguageEntry[] }>("/me/talent/languages/order", { ids: moved(entries, index, direction) });
      setEntries(res.data);
      setMessage({ tone: "success", text: "Order saved." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  /** Only on the user's request: use the listed language instead of their wording. */
  async function link(entry: TalentLanguageEntry, target: { id: string; name: string }) {
    try {
      await api.patch(`/me/talent/languages/${entry.id}`, { language_id: target.id });
      await reload(`Now using the listed language ${target.name}.`);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    }
  }

  async function remove(entry: TalentLanguageEntry) {
    setBusy(true);
    try {
      await api.delete(`/me/talent/languages/${entry.id}`);
      await reload(`${entry.name} removed.`);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">
        Choose languages from the list, or add a language in your own words if it is not there. Include signed languages.
        Everything you add is shown as self-declared. Languages do not change your profile completion.
      </p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {entries.length >= limit ? (
        <FormMessage tone="info">You have added the maximum of {limit} languages. Remove one to add another.</FormMessage>
      ) : pending ? (
        <LanguageForm
          key={pending.languageId ?? pending.customName}
          title={`Add ${pending.name}`}
          onCancel={() => setPending(null)}
          submit={(body) => api.post("/me/talent/languages", { language_id: pending.languageId, custom_name: pending.customName, ...body })}
          onSaved={async () => {
            const name = pending.name;
            setPending(null);
            await reload(`${name} added.`);
          }}
        />
      ) : (
        <TermCombobox
          id="language-search"
          label="Add a language"
          hint="Type at least 2 letters. If your language is not listed, choose “Add … as your own language”."
          noun="language"
          search={search}
          onPick={onPick}
          debounceMs={0}
        />
      )}

      {entries.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No languages added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Add every language you speak, sign, read or write, including your first languages.</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your languages">
          {entries.map((entry, index) =>
            editing?.id === entry.id ? (
              <li key={entry.id}>
                <LanguageForm
                  title={`Edit ${entry.name}`}
                  entry={entry}
                  onCancel={() => setEditing(null)}
                  submit={(body) => api.patch(`/me/talent/languages/${entry.id}`, body)}
                  onSaved={async () => {
                    setEditing(null);
                    await reload("Language updated.");
                  }}
                />
              </li>
            ) : (
              <li key={entry.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <h3 className="font-semibold">{entry.name}</h3>
                    <p className="text-sm">{describeLanguage(entry)}</p>
                  </div>
                  <div className="flex gap-2">
                    {entry.is_first_language && <Badge>First language</Badge>}
                    <VerificationBadge verification={entry.verification} />
                  </div>
                </div>
                {entry.catalogue_match && (
                  <div className="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-secondary/60 p-3 text-sm">
                    <span>This language is listed as {entry.catalogue_match.name}. You can keep your wording or use the listed name.</span>
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      onClick={() => entry.catalogue_match && link(entry, entry.catalogue_match)}
                      aria-label={`Use ${entry.catalogue_match.name} (listed language) instead of ${entry.name}`}
                    >
                      Use {entry.catalogue_match.name}
                    </Button>
                  </div>
                )}
                <ModerationNotice
                  kind="language"
                  entryId={entry.id}
                  entryName={entry.name}
                  moderation={entry.moderation}
                  onRequested={(text) => reload(text)}
                />
                <div className="mt-3">
                  <RecordActions
                    label={entry.name}
                    index={index}
                    count={entries.length}
                    busy={busy}
                    onEdit={() => {
                      setPending(null);
                      setEditing(entry);
                    }}
                    onMove={(d) => move(index, d)}
                    onDelete={() => remove(entry)}
                  />
                </div>
              </li>
            ),
          )}
        </ol>
      )}
    </div>
  );
}

function RadioGroup({
  name,
  legend,
  options,
  value,
  onChange,
  error,
}: {
  name: string;
  legend: string;
  options: readonly { value: string; label: string; definition: string }[];
  value: string;
  onChange: (v: string) => void;
  error?: string;
}) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{legend}</legend>
      <div className="grid gap-2 sm:grid-cols-2">
        {options.map((o) => (
          <label key={o.value} className="flex min-h-11 items-start gap-2 rounded-lg border p-3 text-sm has-checked:border-primary">
            <input type="radio" name={name} value={o.value} checked={value === o.value} onChange={() => onChange(o.value)} className="mt-0.5 size-4 accent-primary" />
            <span>
              <span className="font-medium">{o.label}</span>
              <span className="block text-muted-foreground">{o.definition}</span>
            </span>
          </label>
        ))}
      </div>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </fieldset>
  );
}

function LanguageForm({
  title,
  entry,
  submit,
  onCancel,
  onSaved,
}: {
  title: string;
  entry?: TalentLanguageEntry;
  submit: (body: Record<string, unknown>) => Promise<unknown>;
  onCancel: () => void;
  onSaved: () => Promise<void>;
}) {
  const [mode, setMode] = useState<Mode>(entry?.mode ?? "spoken");
  const [level, setLevel] = useState<string>(entry?.level ?? "");
  const [written, setWritten] = useState<string>(entry?.written ?? "");
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const verb = mode === "signed" ? "sign" : "speak";

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body: Record<string, unknown> = { mode, level: level || null, written: written || null, is_first_language: form.get("is_first_language") === "on" };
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
        setMessage(e.field("limit") ?? e.field("language_id") ?? e.field("custom_name") ?? "Please correct the highlighted fields.");
      } else {
        setMessage(describeError(e));
      }
      setSaving(false);
    }
  }

  return (
    <form aria-label={title} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{title}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      {entry?.source === "custom" && <Field id="custom_name" label="Language name" maxLength={60} defaultValue={entry.custom_name ?? ""} error={errors?.field("custom_name")} />}

      <RadioGroup
        name="mode"
        legend="Is this language spoken or signed?"
        options={[
          { value: "spoken", label: "Spoken", definition: "A language you speak and hear" },
          { value: "signed", label: "Signed", definition: "A sign language" },
        ]}
        value={mode}
        onChange={(v) => setMode(v as Mode)}
      />
      <RadioGroup
        name="level"
        legend={`How well do you ${verb} and understand it?`}
        options={languageLevels}
        value={level}
        onChange={setLevel}
        error={errors?.field("level") ? `Choose how well you ${verb} it.` : undefined}
      />
      <RadioGroup
        name="written"
        legend="How well do you read and write it?"
        options={writtenLevels}
        value={written}
        onChange={setWritten}
        error={errors?.field("written") ? "Choose how well you read and write it." : undefined}
      />
      <label className="flex min-h-11 items-center gap-2 text-sm">
        <input type="checkbox" name="is_first_language" defaultChecked={entry?.is_first_language ?? false} className="size-4 accent-primary" />
        This is a first language (you can have more than one)
      </label>

      <div className="flex gap-2">
        <Button type="submit" disabled={saving}>
          {saving ? "Saving…" : entry ? "Save changes" : "Save language"}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
