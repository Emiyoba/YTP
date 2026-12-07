import type { Metadata } from "next";

import { PaymentPage } from "@/components/payments/wallet-pages";

export const metadata: Metadata = { title: "Payment" };

/** Talent workspace: one payment's status (M4.6, D-122). */
export default function TalentPaymentPage({ params }: PageProps<"/app/talent/wallet/payments/[id]">) {
  return <PaymentPage workspace="talent" id={params.then((p) => p.id)} />;
}
