import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { AdminCertificateView } from "@/components/learning/admin-certificates";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { API_ADMIN_CERTIFICATES, type AdminCertificate } from "@/lib/certificates";

export const metadata: Metadata = { title: "Certificate" };

type Props = PageProps<"/app/admin/learning/certificates/[id]">;

/** M8.8 (L10, L11): one certificate for staff. */
export default function AdminCertificatePage({ params }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/learning/certificates">
        {(user) => (hasPermission(user, "learning.certificates.manage") ? <One params={params} /> : <AccessDenied what="certificates" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function One({ params }: Pick<Props, "params">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: AdminCertificate }>(`${API_ADMIN_CERTIFICATES}/${id}`);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="certificates" />;
  return (
    <>
      <WorkspaceHeading
        title={result.status === "ok" ? result.data.data.reference : "Certificate"}
        intro={
          <Link href="/app/admin/learning/certificates" className="text-primary underline underline-offset-2">
            Back to certificates
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <AdminCertificateView certificate={result.data.data} /> : <FormMessage tone="error">The certificate could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
