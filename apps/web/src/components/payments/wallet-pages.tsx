import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { BuyCredits } from "@/components/payments/buy-credits";
import { PaymentStatusView } from "@/components/payments/payment-status";
import { WalletView } from "@/components/payments/wallet-view";
import { adminGet } from "@/lib/auth/admin-data";
import type { CountryOption, SessionUser } from "@/lib/auth/types";
import { paymentsEnabled, walletPath, type PackageList, type PaymentDetail } from "@/lib/payments";

/**
 * The wallet pages of the Talent and Employer workspaces (M4.6, D-122). They exist only while the
 * person's payment features are switched on (F10); otherwise the address is not found, as in the API.
 */
type Workspace = "talent" | "employer";

function Gated({ workspace, path, children }: { workspace: Workspace; path: string; children: (user: SessionUser) => React.ReactNode }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace={workspace} path={path}>
        {(user) => (paymentsEnabled(user) ? children(user) : notFound())}
      </WorkspaceGate>
    </Suspense>
  );
}

export function WalletPage({ workspace, page }: { workspace: Workspace; page: Promise<string | undefined> }) {
  return <Gated workspace={workspace} path={walletPath(workspace)}>{() => <Wallet workspace={workspace} page={page} />}</Gated>;
}

export function BuyPage({ workspace }: { workspace: Workspace }) {
  return (
    <Gated workspace={workspace} path={`${walletPath(workspace)}/buy`}>
      {() => <Buy workspace={workspace} />}
    </Gated>
  );
}

async function Buy({ workspace }: { workspace: Workspace }) {
  const [packages, countries] = await Promise.all([
    adminGet<PackageList>("/credits/packages"),
    adminGet<{ data: CountryOption[] }>("/reference/countries"),
  ]);
  return (
    <>
      <WorkspaceHeading title="Buy credits" intro="Choose the country you are paying from and a package. You pay on the next step." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {packages.status !== "ok" || countries.status !== "ok" ? (
          <FormMessage tone="error">Packages could not be loaded. Please try again.</FormMessage>
        ) : (
          <BuyCredits base={walletPath(workspace)} countries={countries.data.data} initial={packages.data} />
        )}
      </div>
    </>
  );
}

export function PaymentPage({ workspace, id }: { workspace: Workspace; id: Promise<string> }) {
  return (
    <Gated workspace={workspace} path={walletPath(workspace)}>
      {() => <Payment workspace={workspace} id={id} />}
    </Gated>
  );
}

async function Payment({ workspace, id }: { workspace: Workspace; id: Promise<string> }) {
  const paymentId = await id;
  if (!/^[0-9a-f-]{36}$/i.test(paymentId)) notFound();
  const result = await adminGet<{ data: PaymentDetail }>(`/me/payments/${paymentId}`);
  if (result.status === "not_found") notFound();
  return (
    <>
      <WorkspaceHeading title="Payment" intro="The status of this payment, checked with the payment provider." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status !== "ok" ? (
          <FormMessage tone="error">This payment could not be loaded. Please try again.</FormMessage>
        ) : (
          <PaymentStatusView initial={result.data.data} base={walletPath(workspace)} />
        )}
      </div>
    </>
  );
}

async function Wallet({ workspace, page }: { workspace: Workspace; page: Promise<string | undefined> }) {
  return <WalletView workspace={workspace} page={await page} />;
}
