import type { Metadata } from "next";

import { PaymentPage } from "@/components/payments/wallet-pages";

export const metadata: Metadata = { title: "Payment" };

/** Employer workspace: one payment's status (M4.6, D-122). */
export default function EmployerPaymentPage({ params }: PageProps<"/app/employer/wallet/payments/[id]">) {
  return <PaymentPage workspace="employer" id={params.then((p) => p.id)} />;
}
