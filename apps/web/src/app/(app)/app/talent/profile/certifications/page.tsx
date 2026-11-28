import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CertificationManager } from "@/components/talent/certification-manager";
import { requireUser } from "@/lib/auth/session";
import { getCertifications } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Certifications" };

export default function CertificationsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Certifications />
    </Suspense>
  );
}

async function Certifications() {
  await requireUser({ next: "/app/talent/profile/certifications" });
  const records = await getCertifications();
  if (records.status !== "ok") {
    return <FormMessage tone="error">Your certifications could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="certifications-heading" className="max-w-3xl">
      <h2 id="certifications-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Certifications
      </h2>
      <CertificationManager initial={records.data.data} limit={records.data.limit} />
    </section>
  );
}
