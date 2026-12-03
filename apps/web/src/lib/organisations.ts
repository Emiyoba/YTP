import type { OrganisationRole, OrganisationType } from "@/lib/auth/types";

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
