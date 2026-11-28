import type { Metadata } from "next";

import { AppHeader } from "@/components/app/app-header";
import { SiteFooter } from "@/components/site/site-footer";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * Signed-in area. proxy.ts redirects requests without a session cookie;
 * every page below re-checks the session and its permissions server-side.
 */
export default function AppLayout({ children }: LayoutProps<"/app">) {
  return (
    <>
      <AppHeader />
      <main id="main" className="flex flex-1 flex-col">
        {children}
      </main>
      <SiteFooter />
    </>
  );
}
