"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api-client";
import { API_COURSES, STATUS_LABEL, type AuthoringProvider, type Course, type CourseSummary } from "@/lib/courses";

/**
 * A provider's courses (M8.3 §4.4) and "Start a new course" for those who may write. First data comes from the
 * server page; creating opens the new course's editor.
 */
export function CourseList({ courses, provider, base, readOnlyReason }: { courses: CourseSummary[]; provider: AuthoringProvider | null; base: string; readOnlyReason?: string | null }) {
  const router = useRouter();
  const action = useCourseAction();

  function create(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!provider) return;
    const title = String(new FormData(e.currentTarget).get("new-course-title") ?? "").trim();
    void action.run(async () => {
      const created = await api.post<{ data: Course }>(API_COURSES, { provider_id: provider.id, title });
      router.push(`${base}/${created.data.id}`);
    });
  }

  return (
    <div className="space-y-6">
      {provider?.can_create ? (
        <form aria-label="Start a new course" onSubmit={create} className="space-y-3 rounded-xl border bg-card p-4 sm:p-6" noValidate>
          {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
          <div className="space-y-1.5">
            <Label htmlFor="new-course-title">Course title</Label>
            <input id="new-course-title" name="new-course-title" maxLength={120} className="h-11 w-full rounded-md border bg-background px-3 text-sm" aria-describedby="new-course-hint" aria-invalid={action.errors.title ? true : undefined} />
            <p id="new-course-hint" className="text-xs text-muted-foreground">
              5 to 120 characters. You can change it later. YTP reviews every course before it is published.
            </p>
            {action.errors.title && <p className="text-sm text-destructive">{action.errors.title}</p>}
          </div>
          <Button type="submit" className="min-h-11" disabled={action.pending}>
            {action.pending ? "Creating…" : "Create the course"}
          </Button>
        </form>
      ) : (
        readOnlyReason && <FormMessage tone="info">{readOnlyReason}</FormMessage>
      )}
      {courses.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No courses yet.</p>
      ) : (
        <ul aria-label="Courses" className="divide-y rounded-xl border bg-card">
          {courses.map((c) => (
            <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 p-4">
              <div className="min-w-0">
                <Link href={`${base}/${c.id}`} className="inline-flex min-h-11 items-center font-medium break-words text-primary underline-offset-2 hover:underline">
                  {c.title ?? "Untitled course"}
                </Link>
                <p className="text-sm text-muted-foreground">
                  {STATUS_LABEL[c.version_status ?? "draft"] ?? c.version_status}
                  {c.published_version_no !== null && c.version_status !== "published" && ` (version ${c.published_version_no} published)`} · {c.modules} {c.modules === 1 ? "module" : "modules"} · changed {new Date(c.updated_at).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" })}
                  {c.access === "read" && " · you can read it"}
                </p>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
