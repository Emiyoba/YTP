import type { TalentInvitationStatus } from "@/lib/auth/types";

/** Labels for employer talent discovery (M3.7); keys match the API. */
export const AVAILABILITY_LABEL: Record<string, string> = {
  immediately: "Available immediately",
  within_1_month: "Available within 1 month",
  within_3_months: "Available within 3 months",
  not_available: "Not available at the moment",
};

export const AVAILABILITY_FILTERS = [
  { value: "immediately", label: "Immediately" },
  { value: "within_1_month", label: "Within 1 month" },
  { value: "within_3_months", label: "Within 3 months" },
] as const;

export const CATEGORY_LABEL: Record<string, string> = {
  student: "Student",
  intern: "Intern",
  graduate: "Graduate",
  professional: "Professional",
};

export const INVITATION_STATUS: Record<TalentInvitationStatus, string> = {
  sent: "Waiting for an answer",
  declined: "Declined",
  applied: "Applied",
};

/** The wording employers see on every profile (M3_PLAN §M3.7, D-068). */
export const SELF_DECLARED = "Self-declared. Employers make their own assessment.";
