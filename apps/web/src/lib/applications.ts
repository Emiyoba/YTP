import type { ApplicationStatus } from "@/lib/auth/types";

/** Application statuses in plain words (M3.5). The same labels for applicants and organisations. */
export const APPLICATION_STATUS: Record<ApplicationStatus, string> = {
  submitted: "Sent",
  under_review: "Under review",
  shortlisted: "Shortlisted",
  selected: "Selected",
  unsuccessful: "Not selected",
  withdrawn: "Withdrawn",
};

/** Button labels for the organisation's next steps. */
export const MOVE_LABEL: Partial<Record<ApplicationStatus, string>> = {
  under_review: "Start review",
  shortlisted: "Shortlist",
  selected: "Select",
  unsuccessful: "Mark not selected",
};

/** Profile section names in the snapshot sent with an application. */
export const SECTION_LABEL: Record<string, string> = {
  experience: "Experience",
  education: "Education",
  certifications: "Certifications",
  skills: "Skills",
  languages: "Languages",
  projects: "Projects",
  links: "Links",
};
