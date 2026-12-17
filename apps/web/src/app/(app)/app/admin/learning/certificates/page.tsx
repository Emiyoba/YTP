import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CertificateRows } from "@/components/learning/admin-certificates";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_ADMIN_CERTIFICATES, REFERENCE_PATTERN, type AdminCertificateRow } from "@/lib/certificates";

export const metadata: Metadata = { title: "Certificates" };

type Props = PageProps<"/app/admin/learning/certificates">;

/** M8.8 (L10, L11): find a certificate by reference, and the appeals waiting for a decision. */
export default function AdminCertificatesPage({ searchParams }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/certificates">
        {(user) => (hasPermission(user, "learning.certificates.manage") ? <Certificates searchParams={searchParams} /> : <AccessDenied what="certificates" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Certificates({ searchParams }: Pick<Props, "searchParams">) {
  const { reference } = await searchParams;
  const typed = typeof reference === "string" ? reference.trim() : "";
  const [found, appeals] = await Promise.all([
    typed !== "" && REFERENCE_PATTERN.test(typed) ? adminGet<{ data: AdminCertificateRow[] }>(`${API_ADMIN_CERTIFICATES}?reference=${encodeURIComponent(typed)}`) : null,
    adminGet<{ data: AdminCertificateRow[] }>(`${API_ADMIN_CERTIFICATES}/appeals`),
  ]);
  if (appeals.status === "forbidden") return <AccessDenied what="certificates" />;
  return (
    <>
      <WorkspaceHeading title="Certificates" intro="Find a certificate or record by its reference to revoke or reissue it. Appeals against revocations are decided by a different administrator." />
      <div className="mx-auto w-full max-w-3xl space-y-8 px-4 py-8 sm:px-6">
        <section aria-labelledby="find-heading" className="space-y-3">
          <h2 id="find-heading" className="text-lg font-semibold text-brand-navy">
            Find by reference
          </h2>
          <form method="get" action="/app/admin/learning/certificates" aria-label="Find a certificate" className="flex flex-wrap items-end gap-2">
            <div className="min-w-0 flex-1 space-y-1">
              <Label htmlFor="admin-reference">Reference</Label>
              <input id="admin-reference" name="reference" defaultValue={typed} maxLength={40} spellCheck={false} className="h-11 w-full rounded-md border bg-background px-3 font-mono text-sm" />
            </div>
            <Button type="submit" className="min-h-11">
              Find
            </Button>
          </form>
          {typed !== "" &&
            (found === null || found.status === "ok" ? (
              <CertificateRows rows={found?.status === "ok" ? found.data.data : []} empty="No certificate has that reference." label="Search result" />
            ) : (
              <FormMessage tone="error">The search could not be made. Try again shortly.</FormMessage>
            ))}
        </section>
        <section aria-labelledby="appeals-heading" className="space-y-3">
          <h2 id="appeals-heading" className="text-lg font-semibold text-brand-navy">
            Appeals waiting for a decision
          </h2>
          {appeals.status === "ok" ? (
            <CertificateRows rows={appeals.data.data} empty="No appeals are waiting." label="Appeals waiting for a decision" />
          ) : (
            <FormMessage tone="error">The appeals could not be loaded. Try again shortly.</FormMessage>
          )}
        </section>
      </div>
    </>
  );
}
