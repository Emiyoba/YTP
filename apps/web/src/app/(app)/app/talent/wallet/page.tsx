import type { Metadata } from "next";

import { WalletPage } from "@/components/payments/wallet-pages";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Credits and payments" };

/** Talent workspace wallet (M4.6, D-122). Only while the payment features are switched on. */
export default function TalentWalletPage({ searchParams }: PageProps<"/app/talent/wallet">) {
  return <WalletPage workspace="talent" page={searchParams.then((p) => first(p.page))} />;
}
