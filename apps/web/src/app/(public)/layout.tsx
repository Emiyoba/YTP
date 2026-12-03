import { Suspense } from "react";

import { SessionNav } from "@/components/site/session-nav";
import { SiteFooter } from "@/components/site/site-footer";
import { SiteHeader } from "@/components/site/site-header";

/** Public pages. The header shows the signed-in person, as inside the app, or Log in and Register. */
export default function PublicLayout({ children }: LayoutProps<"/">) {
  return (
    <>
      <SiteHeader
        account={
          <Suspense fallback={<span className="text-sm text-white/60">Loading…</span>}>
            <SessionNav />
          </Suspense>
        }
      />
      <main id="main" className="flex flex-1 flex-col">
        {children}
      </main>
      <SiteFooter />
    </>
  );
}
