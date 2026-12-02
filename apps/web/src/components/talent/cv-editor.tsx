"use client";

import { useState } from "react";

import { CvPreview } from "@/components/talent/cv-preview";
import { CvVersions } from "@/components/talent/cv-versions";
import { templates } from "@/components/talent/cvs-overview";
import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CvContent, CvDraft, CvSectionKey, CvSeries, CvVersionSummary } from "@/lib/auth/types";

export const sectionLabels: Record<CvSectionKey, string> = {
  experience: "Experience",
  education: "Education",
  certifications: "Certifications",
  skills: "Skills",
  languages: "Languages",
  projects: "Projects",
  links: "Links",
  referees: "Referees",
};

export type ProfileItems = Record<CvSectionKey, { id: string; label: string }[]>;

/**
 * The editor of a CV built from the profile (M2 Stage 7, D-094): choose sections and items, their
 * order, contact details, a headline and summary, and the template; preview; save a new version.
 * Item details come from the profile: edit them there.
 */
export function CvEditor({ cv, items, initialPreview }: { cv: CvSeries; items: ProfileItems; initialPreview: CvContent }) {
  const [title, setTitle] = useState(cv.title);
  const [template, setTemplate] = useState<"classic" | "modern">(cv.template ?? "classic");
  const [draft, setDraft] = useState<CvDraft>(cv.draft!);
  const [preview, setPreview] = useState<CvContent>(initialPreview);
  const [versions, setVersions] = useState<CvVersionSummary[]>(cv.versions);
  const [dirty, setDirty] = useState(false);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});

  function change(update: (d: CvDraft) => CvDraft) {
    setDraft((d) => update(structuredClone(d)));
    setDirty(true);
    setMessage(null);
  }

  function move(index: number, direction: -1 | 1) {
    change((d) => {
      const target = index + direction;
      if (target < 0 || target >= d.sections.length) return d;
      [d.sections[index], d.sections[target]] = [d.sections[target], d.sections[index]];
      return d;
    });
  }

  async function save(): Promise<boolean> {
    setBusy(true);
    setErrors({});
    try {
      await api.patch(`/me/cvs/${cv.id}`, { title, template, draft });
      const res = await api.get<{ data: CvContent }>(`/me/cvs/${cv.id}/preview`);
      setPreview(res.data);
      setDirty(false);
      return true;
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors({ title: e.field("title"), phone: e.field("draft.contact.phone"), headline: e.field("draft.headline"), summary: e.field("draft.summary") });
        setMessage({ tone: "error", text: "Some details need attention." });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function saveVersion() {
    if (dirty && !(await save())) return;
    setBusy(true);
    try {
      const res = await api.post<{ data: CvVersionSummary }>(`/me/cvs/${cv.id}/versions`);
      setVersions((v) => [res.data, ...v]);
      setMessage({ tone: "success", text: `Version ${res.data.version_number} saved. It will not change when you edit your profile.` });
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError && e.status === 422 ? (e.field("cv") ?? e.message) : describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  async function refresh() {
    setBusy(true);
    try {
      const res = await api.post<{ data: CvSeries }>(`/me/cvs/${cv.id}/refresh`);
      setDraft(res.data.draft!);
      setPreview((await api.get<{ data: CvContent }>(`/me/cvs/${cv.id}/preview`)).data);
      setDirty(false);
      setMessage({ tone: "success", text: "Updated from your profile. Saved versions are unchanged." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="grid gap-8 lg:grid-cols-2">
      <form
        aria-label="CV contents"
        className="space-y-6"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          void save().then((ok) => ok && setMessage({ tone: "success", text: "Changes saved. The preview is up to date." }));
        }}
      >
        <Field id="cv-title" label="Title" value={title} maxLength={80} error={errors.title} onChange={(e) => { setTitle(e.target.value); setDirty(true); }} />

        <fieldset className="space-y-2">
          <legend className="text-sm font-medium">Template</legend>
          {templates.map((t) => (
            <label key={t.value} className="flex items-center gap-2 text-sm">
              <input type="radio" name="cv-template" value={t.value} checked={template === t.value} onChange={() => { setTemplate(t.value); setDirty(true); }} className="size-4" />
              <span className="font-medium">{t.label}</span> <span className="text-muted-foreground">{t.hint}</span>
            </label>
          ))}
        </fieldset>

        <fieldset className="space-y-2">
          <legend className="text-sm font-medium">Contact details on this CV</legend>
          <p className="text-xs text-muted-foreground">Your name is always shown. Never a photo, NRC, date of birth or gender.</p>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" className="size-4" checked={draft.contact.show_email} onChange={(e) => change((d) => ({ ...d, contact: { ...d.contact, show_email: e.target.checked } }))} />
            Show my email address
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" className="size-4" checked={draft.contact.show_location} onChange={(e) => change((d) => ({ ...d, contact: { ...d.contact, show_location: e.target.checked } }))} />
            Show my town and province
          </label>
          <Field
            id="cv-phone"
            label="Phone number (optional, this CV only)"
            value={draft.contact.phone ?? ""}
            inputMode="tel"
            maxLength={20}
            error={errors.phone}
            hint="Not saved to your profile."
            onChange={(e) => change((d) => ({ ...d, contact: { ...d.contact, phone: e.target.value || null } }))}
          />
        </fieldset>

        <Field id="cv-headline" label="Headline (optional)" value={draft.headline ?? ""} maxLength={120} error={errors.headline} onChange={(e) => change((d) => ({ ...d, headline: e.target.value || null }))} />
        <div className="space-y-1.5">
          <label htmlFor="cv-summary" className="text-sm font-medium">
            Summary (optional)
          </label>
          <textarea
            id="cv-summary"
            value={draft.summary ?? ""}
            maxLength={2000}
            rows={5}
            aria-invalid={errors.summary ? true : undefined}
            onChange={(e) => change((d) => ({ ...d, summary: e.target.value || null }))}
            className="w-full rounded-md border bg-background p-2 text-sm"
          />
          {errors.summary && <p className="text-sm text-destructive">{errors.summary}</p>}
        </div>

        <fieldset className="space-y-3">
          <legend className="text-sm font-medium">Sections and items</legend>
          <p className="text-xs text-muted-foreground">To change an item&apos;s details, edit it in My Talent Profile.</p>
          <ol className="space-y-3">
            {draft.sections.map((section, index) => {
              const label = sectionLabels[section.key];
              const list = items[section.key];
              return (
                <li key={section.key} className="rounded-lg border p-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <label className="flex items-center gap-2 font-medium">
                      <input
                        type="checkbox"
                        className="size-4"
                        checked={section.include}
                        onChange={(e) => change((d) => { d.sections[index].include = e.target.checked; return d; })}
                      />
                      {label}
                    </label>
                    <span className="flex gap-1">
                      <Button type="button" size="sm" variant="outline" className="min-h-11" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move ${label} up`}>
                        Up
                      </Button>
                      <Button type="button" size="sm" variant="outline" className="min-h-11" disabled={index === draft.sections.length - 1} onClick={() => move(index, 1)} aria-label={`Move ${label} down`}>
                        Down
                      </Button>
                    </span>
                  </div>
                  {section.key === "referees" && section.include && (
                    <label className="mt-2 flex items-center gap-2 pl-6 text-sm">
                      <input
                        type="checkbox"
                        className="size-4"
                        checked={draft.references_on_request ?? false}
                        onChange={(e) => change((d) => ({ ...d, references_on_request: e.target.checked }))}
                      />
                      Show &ldquo;References available on request&rdquo; instead of names
                    </label>
                  )}
                  {section.include && list.length > 0 && !(section.key === "referees" && draft.references_on_request) && (
                    <ul className="mt-2 space-y-1 pl-6">
                      {list.map((item) => (
                        <li key={item.id}>
                          <label className="flex items-start gap-2 text-sm">
                            <input
                              type="checkbox"
                              className="mt-0.5 size-4"
                              checked={!section.exclude.includes(item.id)}
                              onChange={(e) =>
                                change((d) => {
                                  const s = d.sections[index];
                                  s.exclude = e.target.checked ? s.exclude.filter((x) => x !== item.id) : [...s.exclude, item.id];
                                  return d;
                                })
                              }
                            />
                            <span className="break-words">{item.label}</span>
                          </label>
                        </li>
                      ))}
                    </ul>
                  )}
                  {section.include && list.length === 0 && <p className="mt-1 pl-6 text-sm text-muted-foreground">Nothing in your profile yet.</p>}
                </li>
              );
            })}
          </ol>
        </fieldset>

        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        <div className="flex flex-wrap gap-2">
          <Button type="submit" variant="outline" className="min-h-11" disabled={busy || !dirty}>
            Save changes
          </Button>
          <Button type="button" className="min-h-11" disabled={busy} onClick={saveVersion}>
            Save as new version
          </Button>
          <Button type="button" variant="ghost" className="min-h-11" disabled={busy} onClick={refresh}>
            Update from my profile
          </Button>
        </div>
        {dirty && <p className="text-sm text-muted-foreground">You have unsaved changes. The preview shows the last saved choices.</p>}
      </form>

      <div className="space-y-6">
        <section aria-labelledby="preview-heading">
          <h3 id="preview-heading" className="mb-2 font-semibold">
            Preview
          </h3>
          <CvPreview content={preview} />
        </section>
        <CvVersions cvId={cv.id} versions={versions} onChange={setVersions} />
      </div>
    </div>
  );
}
