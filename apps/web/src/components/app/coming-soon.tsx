import type { ReactNode } from "react";

import { Badge } from "@/components/ui/badge";

/** A dashboard panel for something not built yet. Never shows figures (D-010). */
export function ComingSoonPanel({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section aria-label={title} className="rounded-xl border bg-card p-5">
      <div className="flex items-start justify-between gap-3">
        <h2 className="font-semibold text-brand-navy">{title}</h2>
        <Badge variant="outline">Coming soon</Badge>
      </div>
      <p className="mt-2 text-sm text-muted-foreground">{children}</p>
    </section>
  );
}

/** Body of a workspace module page that is not available yet. */
export function ComingSoonModule({
  intro,
  features,
}: {
  intro: string;
  features: { title: string; description: string }[];
}) {
  return (
    <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
      <p role="status" className="rounded-lg border border-primary/20 bg-secondary px-4 py-3 text-sm text-secondary-foreground">
        This section is not open yet. It will become available in an upcoming release.
      </p>
      <p className="mt-6 max-w-2xl text-muted-foreground">{intro}</p>
      <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {features.map((f) => (
          <li key={f.title} className="rounded-xl border bg-card p-5">
            <div className="flex items-start justify-between gap-3">
              <h2 className="font-medium">{f.title}</h2>
              <Badge variant="outline">Coming soon</Badge>
            </div>
            <p className="mt-2 text-sm text-muted-foreground">{f.description}</p>
          </li>
        ))}
      </ul>
    </div>
  );
}
