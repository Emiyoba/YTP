import type { MetadataRoute } from "next";

import { siteUrl } from "@/lib/job-alerts";

/** M3.9.4 (D-128): public pages may be indexed; the signed-in workspaces and account pages may not. */
export default function robots(): MetadataRoute.Robots {
  return {
    rules: { userAgent: "*", allow: "/", disallow: ["/app/", "/login", "/register", "/forgot-password", "/reset-password", "/verify-email", "/job-alerts/"] },
    sitemap: `${siteUrl()}/sitemap.xml`,
  };
}
