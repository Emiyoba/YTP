import type { ModerationActionKind } from "@/lib/auth/types";

/** Reasons a person can give when reporting (M3.6); keys match the API. */
export const REPORT_REASONS = [
  { value: "fraud", label: "Fraud or a scam" },
  { value: "asks_for_money", label: "Asks applicants for money" },
  { value: "misleading", label: "Misleading information" },
  { value: "unpaid_as_paid", label: "Unpaid work presented as paid" },
  { value: "discriminatory", label: "Discriminatory" },
  { value: "other", label: "Something else" },
];

export const REASON_LABEL: Record<string, string> = {
  fraud: "Fraud or a scam",
  misleading: "Misleading information",
  discriminatory: "Discriminatory",
  unpaid_as_paid: "Unpaid work presented as paid",
  asks_for_money: "Asks applicants for money",
  contact_in_title: "Contact details in the title",
  other: "Something else",
};

export const ACTION_LABEL: Record<ModerationActionKind, string> = {
  hide_posting: "Hide the posting",
  remove_posting: "Remove the posting",
  restore_posting: "Restore the posting",
  suspend_organisation: "Suspend the organisation",
  lift_suspension: "Lift the suspension",
};

export const ACTION_HELP: Record<ModerationActionKind, string> = {
  hide_posting: "Takes it out of public view and stops applications. You can restore it later.",
  remove_posting: "Takes it down for good. Only an appeal decision can bring it back.",
  restore_posting: "Shows the hidden posting again.",
  suspend_organisation: "Hides the organisation and all its postings, stops publishing and new applications.",
  lift_suspension: "Ends the suspension; everything returns as it was.",
};
