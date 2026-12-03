import type { WorkspaceSlug } from "@/lib/auth/types";

/**
 * Copy for the initial dashboard shells. Every feature listed here is planned,
 * not available, and is labelled "Coming soon" in the UI.
 */
export const workspaceContent: Record<
  Exclude<WorkspaceSlug, "admin">,
  { title: string; intro: string; planned: { title: string; description: string }[] }
> = {
  talent: {
    title: "Talent workspace",
    intro: "Your space to present your talent and find opportunities.",
    planned: [
      { title: "Talent profile", description: "Show your skills, education and experience to verified employers." },
      { title: "Jobs and internships", description: "Find and apply for opportunities across Zambia." },
      { title: "Skills marketplace", description: "Offer your skills as services and get paid for completed work." },
      { title: "Mentorship", description: "Connect with professionals who can guide your career." },
      { title: "Learning Centre", description: "Build job-ready skills with courses and resources." },
    ],
  },
  employer: {
    title: "Employer workspace",
    intro: "Manage your organisation's opportunities for young people.",
    planned: [
      { title: "Verification", description: "Have your organisation verified by the YTP team so it can publish opportunities." },
      { title: "Job and internship postings", description: "Publish opportunities once your organisation is verified." },
      { title: "Applicants", description: "Review applications and shortlist candidates." },
    ],
  },
  client: {
    title: "Client workspace",
    intro: "Hire young professionals for services.",
    planned: [
      { title: "Find services", description: "Browse services offered by young professionals." },
      { title: "Orders", description: "Place orders and confirm completed work." },
    ],
  },
  partner: {
    title: "Training Partner workspace",
    intro: "Offer training and learning resources to young people.",
    planned: [
      { title: "Partner profile", description: "Describe your organisation and the training you offer." },
      { title: "Courses and resources", description: "Publish courses and materials in the Learning Centre." },
      { title: "Learner progress", description: "See enrolments and completions for your courses." },
    ],
  },
  mentor: {
    title: "Mentor workspace",
    intro: "Share your experience with young people.",
    planned: [
      { title: "Mentor profile", description: "Describe your expertise and availability." },
      { title: "Mentorship requests", description: "Accept requests and arrange sessions." },
    ],
  },
};
