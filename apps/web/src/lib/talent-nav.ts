/**
 * Youth (Talent) workspace navigation (D-031). The sidebar and the mobile drawer
 * both render this list, in this order.
 *
 * `available: false` items open a dedicated page marked "Coming soon" until
 * their milestone (committed roadmap, D-032). My Talent Profile and My CVs
 * become functional in M2 stages 2–7.
 */
export type TalentNavItem = {
  href: string;
  label: string;
  icon: "overview" | "profile" | "cvs" | "jobs" | "marketplace" | "mentorship" | "learning" | "wallet" | "settings";
  available: boolean;
  /** Match only the exact path (Overview), not sub-pages. */
  exact?: boolean;
};

export const talentNav: readonly TalentNavItem[] = [
  { href: "/app/talent", label: "Overview", icon: "overview", available: true, exact: true },
  { href: "/app/talent/profile", label: "My Talent Profile", icon: "profile", available: true },
  { href: "/app/talent/cvs", label: "My CVs", icon: "cvs", available: true },
  { href: "/app/talent/jobs", label: "Jobs & Internships", icon: "jobs", available: true },
  { href: "/app/talent/marketplace", label: "Skills Marketplace", icon: "marketplace", available: false },
  { href: "/app/talent/mentorship", label: "Mentorship", icon: "mentorship", available: false },
  { href: "/app/talent/learning", label: "Learning Centre", icon: "learning", available: false },
  { href: "/app/talent/settings", label: "Account Settings", icon: "settings", available: true },
] as const;

/**
 * M4.6 (D-122): the wallet, shown only while the payment features are switched on (F10). It goes just
 * before Account Settings.
 */
export const walletNavItem: TalentNavItem = { href: "/app/talent/wallet", label: "Credits and payments", icon: "wallet", available: true };

export function talentNavFor(payments: boolean): readonly TalentNavItem[] {
  if (!payments) return talentNav;
  return [...talentNav.slice(0, -1), walletNavItem, talentNav[talentNav.length - 1]];
}

export function isCurrent(pathname: string, item: TalentNavItem): boolean {
  if (item.exact) return pathname === item.href;
  return pathname === item.href || pathname.startsWith(`${item.href}/`);
}

/** Copy for each module page while it is not yet available. No figures (D-010). */
export const comingSoon: Record<
  "profile" | "cvs" | "jobs" | "marketplace" | "mentorship" | "learning",
  { title: string; intro: string; features: { title: string; description: string }[] }
> = {
  profile: {
    title: "My Talent Profile",
    intro: "Present your education, skills, experience and projects. Your profile stays private unless you choose otherwise.",
    features: [
      { title: "Personal profile", description: "Biography, location, career interests, preferred industries and availability." },
      { title: "Education and qualifications", description: "Qualifications, institutions, programmes and certifications." },
      { title: "Skills and languages", description: "Skills from a structured catalogue, with your proficiency." },
      { title: "Experience and projects", description: "Work, internships, volunteering, projects and portfolio links." },
      { title: "Privacy", description: "Private by default. You decide whether verified employers can find you." },
    ],
  },
  cvs: {
    title: "My CVs",
    intro: "Upload your existing CV or build one from your profile, and keep several versions.",
    features: [
      { title: "Upload a CV", description: "PDF or Word (DOCX), checked for security before use." },
      { title: "CV builder", description: "Create a CV from your profile and download it as a PDF." },
      { title: "Saved versions", description: "Keep tailored versions; saved versions never change on their own." },
    ],
  },
  jobs: {
    title: "Jobs & Internships",
    intro: "Find and apply for jobs, internships and attachments from organisations across Zambia.",
    features: [
      { title: "Opportunities", description: "Browse opportunities reviewed by the YTP team." },
      { title: "Applications", description: "Apply with your profile and CV, and follow your applications." },
    ],
  },
  marketplace: {
    title: "Skills Marketplace",
    intro: "Offer your skills as services and get paid for completed work.",
    features: [
      { title: "Your services", description: "List the services you offer." },
      { title: "Orders", description: "Receive orders and confirm completed work." },
    ],
  },
  mentorship: {
    title: "Mentorship",
    intro: "Connect with experienced professionals who can guide your career.",
    features: [
      { title: "Find a mentor", description: "Browse mentors by field and request guidance." },
      { title: "Sessions", description: "Arrange and keep track of mentorship sessions." },
    ],
  },
  learning: {
    title: "Learning Centre",
    intro: "Build job-ready skills with courses and learning resources.",
    features: [
      { title: "Courses", description: "Courses and resources from YTP and training partners." },
      { title: "Progress and certificates", description: "Track your learning and earn certificates." },
    ],
  },
};
