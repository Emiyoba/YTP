/** Labels for skills and languages (Stage 4.1), shared by server and client components. */
import type { TalentLanguageEntry } from "@/lib/auth/types";

export const proficiencyLevels = [
  { value: "beginner", label: "Beginner", definition: "I am learning this. I have used it in training or with guidance." },
  { value: "intermediate", label: "Intermediate", definition: "I can use this on my own for everyday tasks." },
  { value: "advanced", label: "Advanced", definition: "I can handle complex tasks without help and can guide others." },
  { value: "expert", label: "Expert", definition: "I have deep, proven experience and can teach or lead others in it." },
] as const;

export const experienceBands = [
  { value: "lt_1", label: "Less than 1 year" },
  { value: "1_2", label: "1–2 years" },
  { value: "3_5", label: "3–5 years" },
  { value: "gt_5", label: "More than 5 years" },
] as const;

export const languageLevels = [
  { value: "basic", label: "Basic", definition: "Simple everyday phrases" },
  { value: "intermediate", label: "Intermediate", definition: "Everyday conversations and routine work topics" },
  { value: "fluent", label: "Fluent", definition: "Easily, including complex or formal topics" },
] as const;

export const writtenLevels = [
  { value: "none", label: "None", definition: "I do not read or write this language" },
  { value: "basic", label: "Basic", definition: "Short, simple texts" },
  { value: "intermediate", label: "Intermediate", definition: "Everyday messages and documents" },
  { value: "fluent", label: "Fluent", definition: "Complex and formal documents" },
] as const;

export const proficiencyLabel = (v: string) => proficiencyLevels.find((p) => p.value === v)?.label ?? v;
export const experienceLabel = (v: string | null) => experienceBands.find((b) => b.value === v)?.label ?? null;

/** "Fluent signing · Written: none" */
export function describeLanguage(entry: Pick<TalentLanguageEntry, "mode" | "level" | "written">): string {
  const verb = entry.mode === "signed" ? "signing" : "speaking";
  const level = languageLevels.find((l) => l.value === entry.level)?.label ?? entry.level;
  const written = writtenLevels.find((l) => l.value === entry.written)?.label ?? entry.written;
  return `${level} ${verb} · Written: ${written.toLowerCase()}`;
}

/** Catalogue status labels (Stage 4.2 admin screens). */
export const statusLabels: Record<string, string> = { active: "Active", inactive: "Inactive (hidden)", retired: "Retired" };
