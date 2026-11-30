import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ReviewsList } from "@/components/talent/reviews-list";
import { requireUser } from "@/lib/auth/session";
import { getOwnerAppeals } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Reviews" };

/** The owner's own reviews (checkpoint 4.3 P6b, D-082). */
export default function ReviewsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Reviews />
    </Suspense>
  );
}

async function Reviews() {
  await requireUser({ next: "/app/talent/profile/reviews" });
  const reviews = await getOwnerAppeals();
  if (reviews.status !== "ok") {
    return <FormMessage tone="error">Your reviews could not be loaded. Try again shortly.</FormMessage>;
  }

  return (
    <section aria-labelledby="reviews-heading" className="max-w-3xl">
      <h2 id="reviews-heading" className="mb-4 text-lg font-semibold text-brand-navy">
        Reviews
      </h2>
      <ReviewsList initial={reviews.data.data} unseen={reviews.data.unseen} asOf={reviews.data.as_of} />
    </section>
  );
}
