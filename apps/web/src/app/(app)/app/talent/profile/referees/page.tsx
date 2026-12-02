import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { RefereesManager } from "@/components/talent/referees-manager";
import { requireUser } from "@/lib/auth/session";
import { getReferees } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Referees" };

export default function RefereesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Referees />
    </Suspense>
  );
}

async function Referees() {
  await requireUser({ next: "/app/talent/profile/referees" });
  const referees = await getReferees();

  return (
    <section aria-labelledby="referees-heading" className="max-w-3xl">
      <h2 id="referees-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Referees
      </h2>
      {referees.status === "ok" ? (
        <RefereesManager initial={referees.data.data} limit={referees.data.limit} />
      ) : (
        <FormMessage tone="error">Your referees could not be loaded. Try again shortly.</FormMessage>
      )}
    </section>
  );
}
