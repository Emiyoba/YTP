/**
 * Central brand configuration.
 * Keep copy factual: no invented statistics, testimonials or partners (D-010).
 *
 * YTP is an application, not an organisational website (IAZ has its own), so
 * there is no public content navigation. The Phase A information pages
 * (/about, /opportunities, /marketplace, /mentorship, /learning) still exist
 * but are intentionally not linked (D-024).
 */
export const site = {
  name: "Youth Talent Portal",
  shortName: "YTP",
  owner: "Interns Association of Zambia",
  ownerShort: "IAZ",
  poweredBy: "Powered by IAZ",
  tagline: "Your Talent. Your Opportunities. Your Future.",
  description:
    "The Youth Talent Portal connects young people in Zambia with jobs, internships, skills work, mentorship and learning. Owned and operated by the Interns Association of Zambia (IAZ).",
} as const;

export type NavItem = { href: string; label: string };

export const authNav = {
  login: { href: "/login", label: "Log in" },
  register: { href: "/register", label: "Register" },
} as const;

/** Returns true when `href` should be shown as the active nav item for `pathname`. */
export function isActivePath(pathname: string, href: string): boolean {
  if (href === "/") return pathname === "/";
  return pathname === href || pathname.startsWith(`${href}/`);
}
