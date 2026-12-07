import type { Metadata } from "next";

import { BuyPage } from "@/components/payments/wallet-pages";

export const metadata: Metadata = { title: "Buy credits" };

/** Talent workspace: buy a credit package (M4.6, D-122). */
export default function TalentBuyCreditsPage() {
  return <BuyPage workspace="talent" />;
}
