import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { DocumentsManager } from "@/components/talent/documents-manager";
import { requireUser } from "@/lib/auth/session";
import { getDocuments } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Documents" };

export default function DocumentsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Documents />
    </Suspense>
  );
}

async function Documents() {
  await requireUser({ next: "/app/talent/profile/documents" });
  const documents = await getDocuments();

  return (
    <section aria-labelledby="documents-heading" className="max-w-3xl">
      <h2 id="documents-heading" className="mb-1 text-lg font-semibold text-brand-navy">
        Documents
      </h2>
      <p className="mb-4 text-sm text-muted-foreground">
        Your documents are private. Only you can see or download them.
      </p>
      {documents.status === "ok" ? (
        <DocumentsManager initial={documents.data} />
      ) : (
        <FormMessage tone="error">Your documents could not be loaded. Try again shortly.</FormMessage>
      )}
    </section>
  );
}
