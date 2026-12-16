import type { Metadata } from "next";
import { Suspense } from "react";

import { CatalogueView } from "@/components/learning/catalogue";
import { PageHero } from "@/components/site/page-hero";
import { first } from "@/lib/auth/admin-data";
import { CATALOGUE_KEYS, catalogueQuery, searchCourses } from "@/lib/catalogue";

export const metadata: Metadata = {
  title: "Learning Centre",
  description: "Free courses from organisations and trainers, reviewed by the YTP team before they are published.",
};

type SearchParams = Promise<Record<string, string | string[] | undefined>>;

/** The public Learning Centre (M8.5, D-238 B1, B12): anyone can browse; taking a course comes later (B3). */
async function Catalogue({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const values = Object.fromEntries(CATALOGUE_KEYS.map((k) => [k, first(params[k])])) as Record<string, string | undefined>;
  const result = await searchCourses(catalogueQuery(values));
  return <CatalogueView values={values} result={result} base="/learning" />;
}

export default function LearningPage(props: { searchParams: SearchParams }) {
  return (
    <>
      <PageHero
        eyebrow="Learning Centre"
        title="Build job-ready skills"
        description="Free courses from organisations and trainers. The YTP team reviews every course before it is published."
      />
      <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
        <Catalogue {...props} />
      </Suspense>
    </>
  );
}
