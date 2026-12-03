import type { EvidenceFileStatus, OrganisationRole, OrganisationType, VerificationStatus } from "@/lib/auth/types";

/** Organisation types (M3.1); keys match the API and the database constraint. */
export const ORGANISATION_TYPES: { value: OrganisationType; label: string }[] = [
  { value: "company", label: "Registered company" },
  { value: "ngo", label: "NGO or association" },
  { value: "government", label: "Government or statutory body" },
  { value: "education", label: "School, college or university" },
  { value: "informal", label: "Informal or small business" },
];

export const typeLabel = (value: OrganisationType) => ORGANISATION_TYPES.find((t) => t.value === value)?.label ?? value;

export const ROLE_NAMES: Record<OrganisationRole, string> = { owner: "Owner", recruiter: "Recruiter" };

export const ROLE_HELP: Record<OrganisationRole, string> = {
  owner: "Manages the organisation, its members and all postings.",
  recruiter: "Creates postings and manages their applications.",
};

/** Verification status in plain words (M3.2). Owners and reviewers see the same labels. */
export const VERIFICATION_LABELS: Record<VerificationStatus, string> = {
  unverified: "Not verified",
  pending: "Waiting for YTP review",
  verified: "Verified organisation",
  changes_requested: "Changes requested",
  rejected: "Not verified (application rejected)",
  expired: "Verification expired",
  suspended: "Suspended",
};

export const FILE_STATUS: Record<EvidenceFileStatus, string> = {
  clean: "Checked",
  checking: "Being checked for security",
  failed: "Could not be checked: remove it and upload again",
  rejected: "Failed the security check: remove it",
  removed: "No longer available",
};

/** "3 Dec 2026", in Lusaka time. */
export const formatDay = (iso: string) =>
  new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Africa/Lusaka" }).format(new Date(iso));
