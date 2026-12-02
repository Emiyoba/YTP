/** Registry reason categories (D-098); keys match the API and the database constraint. */
export const REASON_CATEGORIES: { value: string; label: string }[] = [
  { value: "verification", label: "Verification" },
  { value: "support_request", label: "Support request from the young person" },
  { value: "data_protection_request", label: "Data protection request" },
  { value: "safeguarding", label: "Safeguarding concern" },
  { value: "other", label: "Other" },
];

export const ROLE_LABELS: Record<string, string> = {
  registry_officer: "Registry Officer",
  verification_officer: "Verification Officer",
};

export const categoryLabel = (value: string | null) => REASON_CATEGORIES.find((c) => c.value === value)?.label ?? "—";
