import type { Metadata } from "next";
import { Suspense } from "react";

import { ApiStatus } from "@/components/site/api-status";
import { PageHero } from "@/components/site/page-hero";

export const metadata: Metadata = {
  title: "System status",
  robots: { index: false, follow: false },
};

export default function StatusPage() {
  return (
    <>
      <PageHero
        eyebrow="System"
        title="System status"
        description="Live connection check between the web app and the YTP API."
      />
      <section className="mx-auto w-full max-w-3xl px-4 py-14 sm:px-6">
        <Suspense fallback={<p className="text-muted-foreground">Checking the API…</p>}>
          <ApiStatus />
        </Suspense>
      </section>
    </>
  );
}
