"use client";

import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { LearningCategory } from "@/lib/learning";

/** Course categories (M8.2, Z7): staff add, rename and switch categories on or off. Never deleted. */
export function AdminCategories({ initial }: { initial: LearningCategory[] }) {
  const [categories, setCategories] = useState(initial);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [nameError, setNameError] = useState<string | undefined>();
  const [pending, setPending] = useState(false);

  async function onAdd(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setPending(true);
    setMessage(null);
    setNameError(undefined);
    try {
      const created = (await api.post<{ data: LearningCategory }>("/admin/learning/categories", { name: String(new FormData(form).get("new-category") ?? "").trim() })).data;
      setCategories((all) => [...all, created]);
      form.reset();
      setMessage({ tone: "success", text: `"${created.name}" added.` });
    } catch (e) {
      const field = e instanceof ApiError ? e.field("name") : undefined;
      setNameError(field);
      setMessage({ tone: "error", text: field ?? describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-6">
      <ul aria-label="Course categories" className="divide-y rounded-xl border bg-card">
        {categories.map((c) => (
          <li key={c.id}>
            <CategoryRow category={c} onChange={(next) => setCategories((all) => all.map((x) => (x.id === next.id ? next : x)))} />
          </li>
        ))}
      </ul>
      <form aria-label="Add a course category" onSubmit={onAdd} className="space-y-3 rounded-xl border bg-card p-5" noValidate>
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        <Field id="new-category" label="New category name" maxLength={80} required error={nameError} inputClassName="min-h-11" />
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Adding…" : "Add category"}
        </Button>
      </form>
    </div>
  );
}

function CategoryRow({ category: c, onChange }: { category: LearningCategory; onChange: (c: LearningCategory) => void }) {
  const [editing, setEditing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function save(body: Partial<Pick<LearningCategory, "name" | "active">>) {
    setPending(true);
    setError(null);
    try {
      onChange((await api.put<{ data: LearningCategory }>(`/admin/learning/categories/${c.id}`, body)).data);
      setEditing(false);
    } catch (e) {
      setError(e instanceof ApiError ? (e.field("name") ?? describeError(e)) : describeError(e));
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-2 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm">
          <span className="font-medium">{c.name}</span>
          {!c.active && <span className="ml-2 text-muted-foreground">(switched off: not offered for new courses)</span>}
        </p>
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setEditing((v) => !v)} aria-expanded={editing}>
            Rename {c.name}
          </Button>
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => void save({ active: !c.active })}>
            {c.active ? `Switch off ${c.name}` : `Switch on ${c.name}`}
          </Button>
        </div>
      </div>
      {error && <FormMessage tone="error">{error}</FormMessage>}
      {editing && (
        <form
          aria-label={`Rename category ${c.name}`}
          onSubmit={(e) => {
            e.preventDefault();
            void save({ name: String(new FormData(e.currentTarget).get(`name-${c.id}`) ?? "").trim() });
          }}
          className="flex flex-wrap items-end gap-2"
          noValidate
        >
          <Field id={`name-${c.id}`} label="New name" defaultValue={c.name} maxLength={80} inputClassName="min-h-11" className="min-w-0 flex-1" />
          <Button type="submit" className="min-h-11" disabled={pending}>
            Save name
          </Button>
        </form>
      )}
    </div>
  );
}
