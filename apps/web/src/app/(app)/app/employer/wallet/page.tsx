import type { Metadata } from "next";

import { WalletPage } from "@/components/payments/wallet-pages";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Credits and payments" };

/** Employer workspace wallet (M4.6, D-122). Only while the payment features are switched on. */
export default function EmployerWalletPage({ searchParams }: PageProps<"/app/employer/wallet">) {
  return <WalletPage workspace="employer" page={searchParams.then((p) => first(p.page))} />;
}
