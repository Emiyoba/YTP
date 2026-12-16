import Link from "next/link";
import { BookOpenIcon } from "lucide-react";

import { FormMessage } from "@/components/forms/form-parts";
import { FiltersPanel } from "@/components/opportunities/filters-panel";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  CATALOGUE_KEYS,
  LANGUAGE_OPTIONS,
  LENGTH_OPTIONS,
  LEVEL_OPTIONS,
  PROVIDER_TYPE_OPTIONS,
  catalogueQuery,
  courseImageUrl,
  hoursText,
  languageText,
  type CatalogueCategory,
  type CatalogueCourse,
  type CatalogueSearch,
} from "@/lib/catalogue";
import { LEVEL_LABEL } from "@/lib/courses";
import type { PublicResult } from "@/lib/opportunities";

const control = "min-h-11 w-full rounded-md border bg-background px-2 text-sm";

/** A course's image, or a plain placeholder (B9). Decorative: the title says what the course is. */
export function CourseImage({ course, className }: { course: Pick<CatalogueCourse, "slug" | "has_image">; className?: string }) {
  return course.has_image ? (
    // eslint-disable-next-line @next/next/no-img-element -- served by the API with its own headers
    <img src={courseImageUrl(course.slug)} alt="" className={`aspect-video w-full rounded-lg border bg-white object-cover ${className ?? ""}`} />
  ) : (
    <div aria-hidden="true" className={`flex aspect-video w-full items-center justify-center rounded-lg border bg-secondary/60 ${className ?? ""}`}>
      <BookOpenIcon className="size-10 text-brand-navy/40" />
    </div>
  );
}

/** One course in the results (B5). */
export function CourseCard({ course, base }: { course: CatalogueCourse; base: string }) {
  const facts = [course.level ? LEVEL_LABEL[course.level] : null, hoursText(course.estimated_hours), languageText(course)].filter(Boolean);

  return (
    <article className="flex h-full flex-col gap-3 rounded-xl border bg-card p-4">
      <CourseImage course={course} />
      <div className="space-y-1">
        {course.category && <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{course.category.name}</p>}
        <h3 className="font-semibold text-brand-navy">
          <Link href={`${base}/${course.slug}`} className="underline-offset-2 hover:underline">
            {course.title}
          </Link>
        </h3>
        <p className="text-sm text-muted-foreground">
          {course.provider.name} · {course.provider.kind === "organisation" ? "organisation" : "individual trainer"}
        </p>
      </div>
      {course.summary && <p className="line-clamp-3 text-sm">{course.summary}</p>}
      <p className="mt-auto text-sm text-muted-foreground">{facts.join(" · ")}</p>
    </article>
  );
}

/** Search and filters (B4, B5): a plain GET form, so it works without JavaScript and the address can be shared. */
export function CatalogueSearchForm({ values, categories, action }: { values: Record<string, string | undefined>; categories: CatalogueCategory[]; action: string }) {
  const select = (name: string, label: string, options: { value: string; label: string }[]) => (
    <div className="space-y-1.5">
      <Label htmlFor={`c-${name}`}>{label}</Label>
      <select id={`c-${name}`} name={name} defaultValue={values[name] ?? ""} className={control}>
        <option value="">Any</option>
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </div>
  );

  return (
    <form role="search" aria-label="Find a course" action={action} method="get" className="space-y-4 rounded-xl border bg-card p-5">
      <div className="space-y-1.5">
        <Label htmlFor="c-q">Search</Label>
        <Input id="c-q" name="q" type="search" defaultValue={values.q ?? ""} maxLength={100} placeholder="For example: bookkeeping, customer care" className="min-h-11" />
      </div>
      {select("category", "Category", categories.map((c) => ({ value: c.slug, label: c.name })))}
      {select("level", "Level", LEVEL_OPTIONS)}
      {select("language", "Language", LANGUAGE_OPTIONS)}
      {select("length", "Length", LENGTH_OPTIONS)}
      {select("provider_type", "Offered by", PROVIDER_TYPE_OPTIONS)}
      <div className="flex flex-wrap gap-3">
        <Button type="submit" className="min-h-11">
          Show courses
        </Button>
        <Link href={action} className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
          Clear all
        </Link>
      </div>
    </form>
  );
}

/**
 * The Learning Centre (M8.5 §4.4): the landing parts when nothing is chosen (B12), otherwise the results. Used by the
 * public `/learning` and the signed-in `/app/learning` (B1); `base` is where course pages live.
 */
export function CatalogueView({ values, result, base }: { values: Record<string, string | undefined>; result: PublicResult<CatalogueSearch>; base: string }) {
  const chosen = CATALOGUE_KEYS.some((k) => k !== "page" && values[k]);
  const active = CATALOGUE_KEYS.filter((k) => k !== "page" && k !== "q" && values[k]).length;
  const categories = result.status === "ok" ? result.data.categories : [];
  const page = result.status === "ok" ? result.data.meta : null;
  const link = (n: number) => `${base}${catalogueQuery({ ...values, page: String(n) })}`;
  const withCourses = categories.filter((c) => c.courses > 0);

  return (
    <div className="mx-auto grid w-full max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[18rem_1fr] lg:items-start">
      <aside aria-label="Filters" className="lg:sticky lg:top-20">
        <FiltersPanel active={active}>
          <CatalogueSearchForm values={values} categories={categories} action={base} />
        </FiltersPanel>
      </aside>
      <div className="min-w-0 space-y-8">
        {result.status === "invalid" ? (
          <FormMessage tone="error">Some search choices were not valid. Clear the filters and try again.</FormMessage>
        ) : result.status !== "ok" ? (
          <FormMessage tone="error">Courses could not be loaded. Try again shortly.</FormMessage>
        ) : result.data.meta.total === 0 && !chosen ? (
          <div className="space-y-2 rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">The first courses are on their way.</p>
            <p className="text-sm text-muted-foreground">
              Organisations and trainers are preparing courses, and the YTP team reviews each one before it appears here.
            </p>
            <p className="text-sm text-muted-foreground">
              To offer a course: organisations use the Learning page of their organisation in the Employer workspace;
              individual trainers ask the YTP team for the Training Partner role.
            </p>
          </div>
        ) : result.data.data.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No courses found</p>
            <p className="mt-1 text-sm text-muted-foreground">
              Try fewer words or{" "}
              <Link href={base} className="text-primary underline underline-offset-2">
                clear all filters
              </Link>
              .
            </p>
          </div>
        ) : (
          <>
            {!chosen && withCourses.length > 0 && (
              <section aria-labelledby="categories-heading" className="space-y-3">
                <h2 id="categories-heading" className="text-lg font-semibold text-brand-navy">
                  Browse by category
                </h2>
                <ul aria-label="Categories" className="flex flex-wrap gap-2">
                  {withCourses.map((c) => (
                    <li key={c.slug}>
                      <Link href={`${base}?category=${encodeURIComponent(c.slug)}`} className="inline-flex min-h-11 items-center gap-2 rounded-full border bg-card px-4 text-sm hover:bg-secondary">
                        {c.name}
                        <span className="text-muted-foreground">
                          {c.courses} {c.courses === 1 ? "course" : "courses"}
                        </span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            <section aria-labelledby="results-heading" className="space-y-4">
              <h2 id="results-heading" className="text-lg font-semibold text-brand-navy">
                {chosen ? `${result.data.meta.total} ${result.data.meta.total === 1 ? "course" : "courses"}` : "All courses, newest first"}
              </h2>
              <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Courses">
                {result.data.data.map((c) => (
                  <li key={c.slug}>
                    <CourseCard course={c} base={base} />
                  </li>
                ))}
              </ul>
              {page && page.last_page > 1 && (
                <nav aria-label="Pages" className="flex flex-wrap items-center gap-3 text-sm">
                  {page.current_page > 1 && (
                    <Link className="inline-flex min-h-11 items-center underline" href={link(page.current_page - 1)}>
                      Previous page
                    </Link>
                  )}
                  <span>
                    Page {page.current_page} of {page.last_page}
                  </span>
                  {page.current_page < page.last_page && (
                    <Link className="inline-flex min-h-11 items-center underline" href={link(page.current_page + 1)}>
                      Next page
                    </Link>
                  )}
                </nav>
              )}
            </section>
          </>
        )}
      </div>
    </div>
  );
}
