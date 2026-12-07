import type { Metadata } from "next";

import { BuyPage } from "@/components/payments/wallet-pages";

export const metadata: Metadata = { title: "Buy credits" };

/** Employer workspace: buy a credit package (M4.6, D-122). */
export default function EmployerBuyCreditsPage() {
  return <BuyPage workspace="employer" />;
}
