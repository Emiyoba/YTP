import type { LucideIcon } from "lucide-react";

import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

export type Feature = { title: string; description: string; icon: LucideIcon };

export function FeatureGrid({
  heading,
  intro,
  features,
}: {
  heading: string;
  intro?: string;
  features: readonly Feature[];
}) {
  return (
    <section className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
      <h2 className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">{heading}</h2>
      {intro && <p className="mt-3 max-w-2xl text-muted-foreground">{intro}</p>}
      <ul className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {features.map(({ title, description, icon: Icon }) => (
          <li key={title}>
            <Card className="h-full">
              <CardHeader>
                <span className="mb-2 grid size-10 place-items-center rounded-lg bg-secondary text-primary">
                  <Icon aria-hidden="true" className="size-5" />
                </span>
                <CardTitle className="text-base font-semibold">{title}</CardTitle>
                <CardDescription>{description}</CardDescription>
              </CardHeader>
            </Card>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** Honest notice that a module is planned but not yet available. */
export function ComingSoonNotice({ module }: { module: string }) {
  return (
    <section className="mx-auto w-full max-w-6xl px-4 pb-16 sm:px-6">
      <div className="rounded-xl border border-dashed border-primary/30 bg-secondary/60 p-6">
        <h2 className="font-semibold text-brand-navy">{module} is not open yet</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          This section is being built. The features above describe what is planned; none are
          available yet.
        </p>
      </div>
    </section>
  );
}
