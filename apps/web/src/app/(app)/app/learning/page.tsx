import type { Metadata } from "next";
import { Suspense } from "react";

import { CatalogueView } from "@/components/learning/catalogue";
import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { first } from "@/lib/auth/admin-data";
import { CATALOGUE_KEYS, catalogueQuery, searchCourses } from "@/lib/catalogue";

export const metadata: Metadata = {
  title: "Learning Centre",
  description: "Free courses from organisations and trainers, reviewed by the YTP team before they are published.",
};

type SearchParams = Promise<Record<string, string | string[] | undefined>>;

/** The Learning Centre for signed-in people (M8.5 B1): the public catalogue inside the app, for any account (X1). */
async function Catalogue({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const values = Object.fromEntries(CATALOGUE_KEYS.map((k) => [k, first(params[k])])) as Record<string, string | undefined>;
  const result = await searchCourses(catalogueQuery(values));
  return <CatalogueView values={values} result={result} base="/app/learning" />;
}

export default function AppLearningPage(props: { searchParams: SearchParams }) {
  return (
    <>
      <WorkspaceHeading title="Learning Centre" intro="Free courses from organisations and trainers. The YTP team reviews every course before it is published." />
      <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
        <Catalogue {...props} />
      </Suspense>
    </>
  );
}
