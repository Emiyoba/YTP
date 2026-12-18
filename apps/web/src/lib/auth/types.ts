/** Shapes returned by the YTP API (apps/api MeResource / AdminUserResource). */

import type { Allowance } from "@/lib/entitlements";

export type WorkspaceSlug = "talent" | "employer" | "client" | "mentor" | "partner" | "admin";

export type SessionUser = {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email: string;
  email_verified: boolean;
  status: "active" | "suspended";
  roles: { slug: string; name: string; workspace: WorkspaceSlug }[];
  permissions: string[];
  workspaces: { slug: WorkspaceSlug; name: string }[];
  active_workspace: WorkspaceSlug | null;
  /** Optional features the screens may show (M4.6, D-122). Absent from older API responses. */
  features?: { payments: boolean };
};

export type AdminUser = {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email: string;
  email_verified: boolean;
  status: "active" | "suspended";
  suspended_at: string | null;
  last_login_at: string | null;
  created_at: string | null;
  roles: { slug: string; name: string }[];
  can: { suspend: boolean; reactivate: boolean; assign_roles: boolean };
};

export type AdminRole = {
  slug: string;
  name: string;
  description: string;
  workspace: WorkspaceSlug;
  assignable: boolean;
};

export type AuditEntry = {
  id: string;
  action: string;
  actor: { id: string; name: string | null; email: string | null } | null;
  subject_type: string | null;
  subject_id: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  user_agent: string | null;
  created_at: string;
};

export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
};

/** A request for a role that needs YTP approval (Employer, Mentor, Training Partner). */
export type RoleRequest = {
  id: string;
  role: { slug: string; name: string };
  status: "pending" | "approved" | "rejected";
  message: string | null;
  review_note: string | null;
  reviewed_at: string | null;
  created_at: string;
  user?: { id: string; full_name: string; email: string; email_verified: boolean };
  reviewer?: string | null;
  /** M3.2: on Employer requests in the review queue. */
  organisations?: { id: string; name: string; role: "owner" | "recruiter"; verification_status: VerificationStatus }[];
};

export type RequestableRole = { slug: string; name: string; description: string };

/** Selectable reference data (active entries). */
export type ReferenceOption = { id: string; slug: string; name: string; alternative_names?: string[] };

/** The owner's own talent profile (apps/api TalentProfileResource). */
export type TalentProfile = {
  id: string;
  category: "student" | "intern" | "graduate" | "professional";
  headline: string | null;
  bio: string | null;
  province: { id: string; name: string; active: boolean } | null;
  town: string | null;
  availability: "immediately" | "within_1_month" | "within_3_months" | "not_available";
  availability_note: string | null;
  open_to: string[];
  industries: { id: string; name: string; active: boolean }[];
  career_interests: string[];
  visibility: "private" | "discoverable";
  updated_at: string | null;
};

/** Profile completion checklist: not a rating of the person. */
export type Completeness = {
  percent: number;
  completed: number;
  total: number;
  items: { key: string; label: string; done: boolean; section: string; href: string }[];
  note: string;
};

export type PrivacyState = {
  has_profile: boolean;
  visibility: "private" | "discoverable";
  employer_discovery_active: boolean;
  /** M3.7: members of verified organisations can find the profile now (current consent version). */
  findable: boolean;
  consent: {
    purpose: string;
    granted: boolean;
    granted_at: string | null;
    policy_version: string | null;
    current_policy_accepted: boolean;
  };
  policy: { version: string; title: string; text: string };
};

export type ConsentEntry = {
  id: string;
  purpose: string;
  action: "granted" | "withdrawn";
  policy_version: string;
  channel: string;
  created_at: string;
};

/** Verification presentation. Always self-declared in M2 (D-051). */
export type Verification = { status: string; label: string };

export type CountryOption = ReferenceOption & { iso_alpha2: string };

export type EducationRecord = {
  id: string;
  level: string;
  institution_name: string;
  qualification: string;
  field_of_study: string | null;
  country: { id: string; iso_alpha2: string; name: string; active: boolean } | null;
  location: string | null;
  start_date: string;
  end_date: string | null;
  status: "in_progress" | "completed" | "awaiting_results" | "discontinued";
  grade: string | null;
  description: string | null;
  position: number;
  verification: Verification;
  /** Supporting documents attached by the owner (M2 Stage 6.3). */
  evidence?: EvidenceItem[];
};

/** Stage 5.1: an experience record (D-084). Always self-declared in M2 (D-051). */
export type ExperienceRecord = {
  id: string;
  type: string;
  title: string;
  organisation: string;
  location: string | null;
  start_date: string;
  end_date: string | null;
  is_current: boolean;
  description: string | null;
  position: number;
  verification: Verification;
  /** Supporting documents attached by the owner (M2 Stage 6.3). */
  evidence?: EvidenceItem[];
};

/** Stage 5.2: a project, portfolio item or achievement (D-084). No verification. */
export type ProjectRecord = {
  id: string;
  type: string;
  title: string;
  role: string | null;
  description: string | null;
  start_date: string | null;
  end_date: string | null;
  url: string | null;
  position: number;
  /** Supporting documents attached by the owner (M2 Stage 6.3). */
  evidence?: EvidenceItem[];
};

/** Stage 5.3: a profile link (D-084). https only. */
export type LinkRecord = {
  id: string;
  kind: "portfolio" | "linkedin" | "github" | "website" | "other";
  label: string;
  url: string;
  position: number;
};

export type CertificationRecord = {
  id: string;
  name: string;
  issuer: string;
  issued_on: string | null;
  expires_on: string | null;
  is_expired: boolean;
  credential_id: string | null;
  credential_url: string | null;
  position: number;
  verification: Verification;
  /** M8.8 (L8): a certificate issued through YTP can only be removed; it links to its public check. */
  source?: "self" | "ytp_learning";
  verify_url?: string | null;
  /** Supporting documents attached by the owner (M2 Stage 6.3). */
  evidence?: EvidenceItem[];
};

/** Stage 4.1: a catalogue skill returned by search (D-056). */
export type SkillSearchResult = {
  id: string;
  name: string;
  category: { id: string; name: string } | null;
  type: "technical" | "transferable";
  matched_alias: string | null;
};

/** A skill on the user's profile: catalogue or the user's own wording, both self-declared (D-064). */
export type TalentSkillEntry = {
  id: string;
  name: string;
  source: "catalogue" | "custom";
  skill: {
    id: string;
    name: string;
    category: { id: string; name: string } | null;
    type: string;
    active: boolean;
    replaced_by: { id: string; name: string } | null;
  } | null;
  custom_name: string | null;
  catalogue_match: { id: string; name: string } | null;
  proficiency: "beginner" | "intermediate" | "advanced" | "expert";
  experience: "lt_1" | "1_2" | "3_5" | "gt_5" | null;
  is_top: boolean;
  verification: Verification;
  moderation?: EntryModeration;
};

/**
 * Owner-only moderation status of a skill or language (checkpoint 4.3). Never
 * contains the restriction reason (D-077), and has no appeal id: withdrawal is
 * offered on the Reviews page only (D-082).
 */
export type EntryModeration = {
  hidden_from_others: boolean;
  exception: boolean;
  appeal: { status: string; case_reference: string; decision_note_for_owner: string | null } | null;
};

/** A language on the user's profile: reference or custom, spoken or signed (D-065, D-069). */
export type TalentLanguageEntry = {
  id: string;
  name: string;
  source: "catalogue" | "custom";
  language: { id: string; name: string; active: boolean } | null;
  custom_name: string | null;
  catalogue_match: { id: string; name: string } | null;
  mode: "spoken" | "signed";
  level: "basic" | "intermediate" | "fluent";
  written: "none" | "basic" | "intermediate" | "fluent";
  is_first_language: boolean;
  position: number;
  verification: Verification;
  moderation?: EntryModeration;
};

/** Stage 4.2: catalogue administration (D-056, D-071). */
export type CatalogueCategory = { id: string; slug: string; name: string; description: string; status: string; sort_order: number; skill_count?: number };

export type CatalogueSkill = {
  id: string;
  slug: string;
  name: string;
  category: { id: string; name: string } | null;
  type: "technical" | "transferable";
  description: string | null;
  status: "active" | "inactive" | "retired";
  source: string;
  aliases: { id: string; alias: string }[];
  replaced_by: { id: string; name: string } | null;
  updated_at: string | null;
};

/** An anonymous custom-term summary: a normalised term and a count only, never who uses it. */
export type CatalogueTermRow = {
  term_key: string;
  sample: string;
  users: number | null;
  status: "open" | "added" | "aliased" | "dismissed";
  result: string | null;
  reviewed_at: string | null;
  note: string | null;
};

/**
 * One of the owner's own appeals (GET me/moderation/appeals, checkpoint 4.3 P6b).
 * The API sends `wording: null` once redacted; there is no entry id, so the
 * screen can never reconstruct redacted wording from the owner's entries.
 */
export type OwnerAppeal = {
  id: string;
  case_reference: string;
  entry_type: string;
  entry_removed: boolean;
  wording: string | null;
  wording_redacted: boolean;
  status: string;
  decision_note_for_owner: string | null;
  submitted_at: string | null;
  decided_at: string | null;
  identity_notices: { accessed_on: string; case_reference: string }[];
};

/** `as_of` is generated by the server and must be sent back unchanged to mark the list read (D-079). */
export type OwnerAppealsResponse = { data: OwnerAppeal[]; daily_limit: number; unseen: number; as_of: string };

/** Checkpoint 4.3 P7: moderator views (content.moderate). No appellant identity except on reveal. */
export type ModerationRestriction = {
  id: string;
  kind: "skill" | "language";
  term: string;
  reason: string;
  internal_note: string | null;
  status: "active" | "lifted";
  restricted_at: string | null;
  lifted_at: string | null;
  reason_history: { previous_reason: string; new_reason: string; rationale: string; changed_at: string | null }[];
};

export type ModerationAppealView = {
  id: string;
  case_reference: string;
  entry_type: "skill" | "language";
  entry_removed: boolean;
  wording: string | null;
  wording_redacted: boolean;
  message: string | null;
  status: "pending" | "upheld" | "exception_granted" | "withdrawn" | "superseded";
  restriction: { id: string; kind: string; reason: string; status: string } | null;
  decision_note_for_owner: string | null;
  internal_note: string | null;
  submitted_at: string | null;
  decided_at: string | null;
  history: { case_reference: string; status: string; submitted_at: string | null; decided_at: string | null }[];
};

export type IdentityNoticeView = {
  id: string;
  case_reference: string | null;
  accessed_at: string | null;
  reason: string;
  notice_status: "delayed" | "sent" | "not_deliverable";
  delay_basis: "legal" | "safety" | null;
  delay_reason: string | null;
  delay_review_due_at: string | null;
  review_due_soon: boolean;
  release_type: string | null;
  notified_at: string | null;
};

export type RedactionRequestView = {
  id: string;
  case_reference: string | null;
  entry_type: string | null;
  appeal_status: string | null;
  wording_redacted: boolean;
  redaction_reason: string;
  request_rationale: string;
  status: "pending" | "approved" | "rejected" | "cancelled";
  requested_by: { id: string; name: string | null } | null;
  requested_at: string | null;
  decided_by: { id: string; name: string | null } | null;
  decided_at: string | null;
  decision_rationale: string | null;
  approval_available: boolean | null;
};

/** M2 Stage 6: a private document's security-check state (D-038). Only `clean` is usable. */
export type DocumentStatus = "pending" | "clean" | "infected" | "failed";

/** A private document as listed to its owner (D-088). Never includes storage keys or hashes. */
export type DocumentItem = {
  id: string;
  name: string;
  type: "pdf" | "jpg" | "png";
  size_bytes: number;
  status: DocumentStatus;
  uploaded_at: string;
  checked_at: string | null;
  used_in: { record_type: EvidenceRecordType; record_id: string }[];
};

export type DocumentsResponse = {
  data: DocumentItem[];
  meta: { used_bytes: number; limit_bytes: number; scanner_available: boolean };
};

export type EvidenceRecordType = "education" | "certification" | "experience" | "project";

/** A supporting document attached to one of the owner's records (Stage 6.3). */
export type EvidenceItem = {
  document_id: string;
  name: string;
  type: "pdf" | "jpg" | "png";
  size_bytes: number;
  status: DocumentStatus;
  attached_at: string;
};

/** M2 Stage 7: CVs (D-094). */
export type CvSectionKey = "experience" | "education" | "certifications" | "skills" | "languages" | "projects" | "links" | "referees";

export type CvDraft = {
  contact: { show_email: boolean; show_location: boolean; phone: string | null };
  references_on_request?: boolean;
  headline: string | null;
  summary: string | null;
  sections: { key: CvSectionKey; include: boolean; exclude: string[] }[];
};

export type CvVersionSummary = {
  id: string;
  version_number: number;
  source: "built" | "refreshed" | "duplicated" | "uploaded";
  created_at: string;
  is_primary: boolean;
};

export type CvSeries = {
  id: string;
  title: string;
  kind: "built" | "uploaded";
  template: "classic" | "modern" | null;
  draft: CvDraft | null;
  pending_upload: { name: string; type: string; status: DocumentStatus } | null;
  versions: CvVersionSummary[];
  created_at: string;
  updated_at: string;
};

export type CvsResponse = { data: CvSeries[]; meta: { limit: number; primary_version_id: string | null } };

/** A CV's content as previewed or saved: copied profile data with labels already applied. */
export type CvContent = {
  schema: number;
  template: "classic" | "modern";
  title: string;
  contact: { name: string; email?: string; location?: string; phone?: string };
  headline: string | null;
  summary: string | null;
  sections: { key: CvSectionKey; title: string; on_request?: boolean; items: Record<string, string | boolean | null>[] }[];
};

/** M2 Stage 7.6: a referee (D-096). Optional, at most five; shown only on CVs that include them. */
export type RefereeRecord = {
  id: string;
  full_name: string;
  job_title: string | null;
  organisation: string | null;
  relationship: string | null;
  phone: string | null;
  email: string | null;
  permission_confirmed_at: string;
  position: number;
};

/** M2 Stage 8 (D-098): registry governance. */
export type RegistryReason = { reason_category: string; reason: string };
export type RegistrySearchResult = { id: string; name: string; province: string | null; joined: string };
export type RegistryDocument = { id: string; name: string; type: string; size_bytes: number; uploaded_at: string };
export type RegistryProfileView = {
  user_id: string;
  name: string;
  account_status: string;
  joined: string;
  profile: {
    category: string;
    headline: string | null;
    bio: string | null;
    province: string | null;
    town: string | null;
    availability: string;
    visibility: string;
  } | null;
  sections: Record<string, Record<string, string | boolean | null>[]>;
  documents?: RegistryDocument[];
};
export type RegistryAccessEntry = {
  id: string;
  actor: { id: string; name: string | null; email: string | null };
  actor_role: string | null;
  subject: { id: string; name: string | null } | null;
  resource_type: "search" | "profile" | "document";
  resource_id: string | null;
  reason_category: string | null;
  reason: string | null;
  outcome: "granted" | "denied";
  created_at: string;
};
export type MyRegistryAccess = {
  id: string;
  role: string;
  resource: string;
  resource_type: "profile" | "document";
  reason_category: string | null;
  reason: string | null;
  accessed_at: string;
};

/** M3.1 (D-102): employer organisations. */
export type OrganisationType = "company" | "ngo" | "government" | "education" | "informal";
export type OrganisationRole = "owner" | "recruiter";
export type Organisation = {
  id: string;
  name: string;
  type: OrganisationType;
  description: string | null;
  industry: { id: string; name: string } | null;
  province: { id: string; name: string } | null;
  town: string | null;
  website: string | null;
  contact_email: string;
  contact_phone: string | null;
  logo: { status: "ready" | "checking" | "failed" | "rejected"; url: string | null } | null;
  verification: { status: VerificationStatus; verified_at: string | null; expires_at: string | null };
  /** M3.6: suspended by YTP moderation. */
  suspended?: boolean;
  my_role: OrganisationRole;
  created_at: string;
};

/** M3.2 organisation verification. */
export type VerificationStatus = "unverified" | "pending" | "verified" | "changes_requested" | "rejected" | "expired" | "suspended";
export type EvidenceFileStatus = "clean" | "checking" | "failed" | "rejected" | "removed";
export type VerificationHistoryEntry = { from: VerificationStatus; to: VerificationStatus; at: string; reason: string | null };
export type VerificationOverview = {
  status: VerificationStatus;
  verified_at: string | null;
  expires_at: string | null;
  locked: boolean;
  can_submit: boolean;
  checklist: { kind: string; label: string; required: boolean; provided: boolean }[];
  evidence: { id: string; kind: string; kind_label: string; name: string | null; size_bytes: number; status: EvidenceFileStatus; uploaded_at: string }[];
  request: {
    id: string;
    status: "pending" | "verified" | "changes_requested" | "rejected" | "withdrawn";
    representative_name: string | null;
    representative_position: string | null;
    submitted_at: string;
    decided_at: string | null;
    decision_reason: string | null;
  } | null;
  history: VerificationHistoryEntry[];
  declaration: string;
  max_files: number;
};
export type ReviewQueueItem = {
  id: string;
  name: string;
  type: OrganisationType;
  verification_status: VerificationStatus;
  submitted_at: string | null;
  owners_count: number;
};
export type OrganisationReview = {
  organisation: Omit<Organisation, "my_role">;
  owners: { name: string; email: string; joined_at: string }[];
  members_count: number;
  is_member: boolean;
  checklist: { kind: string; label: string }[];
  request: {
    id: string;
    status: "pending" | "verified" | "changes_requested" | "rejected" | "withdrawn";
    representative_name: string;
    representative_position: string;
    declaration: string | null;
    submitted_by: { name: string; email: string } | null;
    submitted_at: string;
    decided_at: string | null;
    decision_reason: string | null;
    reviewer: string | null;
  } | null;
  evidence: { id: string; kind: string; kind_label: string; name: string | null; status: EvidenceFileStatus }[];
  history: (VerificationHistoryEntry & { actor: string | null })[];
};
export type OrganisationMemberEntry = { id: string; name: string; email: string; role: OrganisationRole; joined_at: string; is_me: boolean };
export type OrganisationInvitationEntry = { id: string; email: string; role: OrganisationRole; invited_by: string | null; expires_at: string };
export type MembersResponse = { data: OrganisationMemberEntry[]; invitations: OrganisationInvitationEntry[]; limit: number };
export type MyOrganisationInvitation = {
  id: string;
  organisation: { id: string; name: string };
  role: OrganisationRole;
  invited_by: string | null;
  expires_at: string;
};

/** M3.3 job and internship postings. */
export type PostingType = "job" | "internship";
export type PostingStatus = "draft" | "published" | "closed" | "archived";
export type PostingSummary = {
  id: string;
  type: PostingType;
  title: string;
  status: PostingStatus;
  closing_date: string | null;
  published_at: string | null;
  created_by: string | null;
  can_manage: boolean;
  moderation_status?: "visible" | "hidden" | "removed";
  updated_at: string;
};
export type Posting = PostingSummary & {
  description: string | null;
  responsibilities: string | null;
  requirements: string | null;
  education_level: string | null;
  experience_level: string | null;
  province: { id: string; name: string } | null;
  town: string | null;
  work_arrangement: string | null;
  employment_type: string | null;
  openings: number | null;
  opens_on: string | null;
  questions: string[];
  pay_min: number | null;
  pay_max: number | null;
  pay_period: string | null;
  duration_weeks: number | null;
  is_paid: boolean | null;
  supervisor_role: string | null;
  learning_objectives: string | null;
  counts_as_attachment: boolean | null;
  skills: { skill_id: string | null; name: string; custom: boolean }[];
  missing: { field: string; label: string }[];
  closed_at: string | null;
  closed_reason: "deadline" | "by_hand" | null;
  reopened_at: string | null;
  reopen_refusal: string | null;
  revisions: { at: string; fields: string[] }[];
};

/** M3.4 public opportunities. */
export type OpportunityOrganisation = { id: string; name: string; logo_url: string | null; verified_at: string | null; location: string | null };
export type OpportunitySummary = {
  id: string;
  type: PostingType;
  title: string;
  status: "open" | "closed";
  organisation: OpportunityOrganisation;
  province: string | null;
  town: string | null;
  work_arrangement: string | null;
  employment_type: string | null;
  experience_level: string | null;
  is_paid: boolean | null;
  pay: { min: number; max: number | null; period: string } | null;
  duration_weeks: number | null;
  openings: number | null;
  closes_at: string | null;
  closing_date: string | null;
  published_at: string | null;
};
export type Opportunity = OpportunitySummary & {
  description: string | null;
  responsibilities: string | null;
  requirements: string | null;
  education_level: string | null;
  opens_on: string | null;
  supervisor_role: string | null;
  learning_objectives: string | null;
  counts_as_attachment: boolean | null;
  questions: string[];
  skills: string[];
  terms_changed_at: string[];
};
export type OpportunitySearch = {
  data: OpportunitySummary[];
  meta: { current_page: number; last_page: number; total: number };
  filters: { provinces: { id: string; name: string }[]; industries: { id: string; name: string }[] };
};
export type PublicOrganisation = OpportunityOrganisation & {
  type: OrganisationType;
  description: string | null;
  industry: string | null;
  website: string | null;
  postings: OpportunitySummary[];
};
export type SavedOpportunityEntry = {
  saved_at: string;
  available: boolean;
  posting: OpportunitySummary | { id: string; title: string; organisation: { name: string } };
};

/** M3.5 applications. */
export type ApplicationStatus = "submitted" | "under_review" | "shortlisted" | "selected" | "unsuccessful" | "withdrawn";
export type ApplicationAnswer = { question: string; answer: string | null };
export type ApplyOptions = {
  posting: OpportunitySummary & { questions: string[] };
  already_applied: string | null;
  cv_versions: { id: string; title: string | null; version_number: number; source: "builder" | "upload"; ready: boolean; saved_at: string }[];
  documents: { id: string; name: string | null; size_bytes: number }[];
  limits: { documents: number; cover_note: number; answer: number };
};
export type ProfileSnapshot = {
  name: string;
  email: string;
  self_declared: boolean;
  profile: { category: string | null; headline: string | null; bio: string | null; province: string | null; town: string | null; availability: string | null } | null;
  sections: Record<string, Record<string, unknown>[]>;
  taken_at: string;
};
export type ApplicationPreview = {
  organisation: string;
  posting: string;
  cv: { title: string | null; version_number: number; source: "builder" | "upload" };
  documents: { id: string; name: string | null }[];
  cover_note: string | null;
  answers: ApplicationAnswer[];
  profile: ProfileSnapshot;
};
export type MyApplicationSummary = {
  id: string;
  status: ApplicationStatus;
  submitted_at: string;
  posting: { id: string; title: string; type: PostingType; status: PostingStatus; organisation: string };
};
export type MyApplication = MyApplicationSummary & {
  cv: { title: string | null; source: "builder" | "upload" | null };
  documents: { id: string; name: string | null }[];
  cover_note: string | null;
  answers: ApplicationAnswer[];
  history: { status: ApplicationStatus; by: "applicant" | "organisation" | "system"; at: string }[];
  views: { organisation: string; resource: "cv" | "document"; at: string }[];
  terms_changed_at: string[];
  interviews: Interview[];
  can_withdraw: boolean;
  can_delete: boolean;
};
export type ApplicantListEntry = { id: string; name: string | null; status: ApplicationStatus; submitted_at: string; anonymised: boolean };
export type ApplicantReview = {
  id: string;
  status: ApplicationStatus;
  submitted_at: string;
  decided_at: string | null;
  anonymised: boolean;
  profile: ProfileSnapshot | null;
  cv: { title: string | null; source: "builder" | "upload" | null } | null;
  documents: { id: string; name: string | null }[];
  cover_note: string | null;
  answers: ApplicationAnswer[];
  history: { status: ApplicationStatus; by: string; actor: string | null; at: string }[];
  notes: { id: string; author: string | null; body: string; at: string }[];
  moves: ApplicationStatus[];
  interviews: Interview[];
};

/** M3.6 reporting and moderation. */
export type ModerationActionKind = "hide_posting" | "remove_posting" | "restore_posting" | "suspend_organisation" | "lift_suspension";
export type ModerationAction = {
  id: string;
  action: ModerationActionKind;
  label: string;
  reason: string;
  posting: { id: string; title: string } | null;
  at: string;
  reversed: boolean;
  appeal: { status: "pending" | "upheld" | "overturned"; decision_reason: string | null } | null;
  moderator: string | null;
  can_appeal?: boolean;
};
export type ModerationQueueRow = {
  organisation: { id: string; name: string | null; suspended: boolean };
  posting: { id: string; title: string | null; moderation_status: string | null } | null;
  reports: number;
  automatic: boolean;
  reasons: string[];
  latest: string;
};
export type ModerationTarget = {
  organisation: { id: string; name: string; verified: boolean; suspended: boolean; suspended_at: string | null };
  posting: {
    id: string;
    title: string;
    type: string;
    status: string;
    moderation_status: "visible" | "hidden" | "removed";
    description: string | null;
    responsibilities: string | null;
    requirements: string | null;
    is_paid: boolean | null;
    pay_min: number | null;
    pay_max: number | null;
    pay_period: string | null;
  } | null;
  reports: { id: string; reason: string; reason_label: string; details: string | null; automatic: boolean; status: string; at: string;
    /** M3.7: a reported invitation to apply (what the organisation sent). */
    invitation?: { posting_title: string | null; message: string | null; sent_at: string } | null }[];
  actions: ModerationAction[];
  available: ModerationActionKind[];
};
export type ModerationAppeal = {
  id: string;
  organisation: { id: string; name: string | null };
  action: ModerationAction;
  message: string;
  status: "pending" | "upheld" | "overturned";
  mine: boolean;
  decided_by: string | null;
  decision_reason: string | null;
  at: string;
};

/* M3.7 employer talent discovery (consented profiles only). */
export type TalentCard = {
  id: string;
  name: string | null;
  category: string | null;
  headline: string | null;
  province: string | null;
  town: string | null;
  availability: string | null;
  top_skills: string[];
  self_declared: boolean;
};
export type TalentSearchResult = { data: TalentCard[]; meta: { current_page: number; last_page: number; total: number } };
export type TalentProfileOpened = {
  profile: {
    id: string;
    name: string;
    self_declared: boolean;
    category: string | null;
    headline: string | null;
    bio: string | null;
    province: string | null;
    town: string | null;
    availability: string | null;
    availability_note: string | null;
    open_to: string[];
    career_interests: string[];
    industries: string[];
  };
  sections: Record<string, Record<string, unknown>[]>;
  invitations: { id: string; posting_id: string; posting_title: string | null; status: TalentInvitationStatus; created_at: string }[];
  postings: { id: string; title: string; type: string }[];
  invitations_left_today: number;
  /** M5a pilot (D-139): the limit, why, and where to ask for more. */
  invitation_allowance?: Allowance & { left: number; allowances_path: string };
};
export type TalentInvitationStatus = "sent" | "declined" | "applied";
export type MyTalentInvitation = {
  id: string;
  status: TalentInvitationStatus;
  message: string | null;
  created_at: string;
  responded_at: string | null;
  organisation: { id: string; name: string | null };
  posting: { id: string; title: string; type: string; closes_at: string | null; accepting_applications: boolean } | null;
};
export type MyProfileView = { id: string; organisation: string | null; viewed_at: string };

/** M3.8 (D-113): one entry in the signed-in person's notification list for a workspace. */
export type NotificationEntry = {
  id: string;
  kind: string | null;
  title: string;
  body: string;
  link: string | null;
  read: boolean;
  created_at: string;
};

/** M7.8a (D-189): "mentorship" is the mentorship list, for anyone signed in; M8.10 (N1, D-262) "learning" likewise. */
export type NotificationWorkspace = "talent" | "employer" | "mentorship" | "learning";

export type NotificationsResponse = {
  data: NotificationEntry[];
  unread: number;
  meta: { current_page: number; last_page: number; total: number };
};

/** M3.9.1 saved searches and job alerts (D-128). */
export type SavedSearchFilters = Partial<Record<"q" | "type" | "province" | "arrangement" | "experience" | "industry" | "paid", string>> & { remote?: boolean };
export type SavedSearch = {
  id: string;
  name: string;
  filters: SavedSearchFilters;
  alerts_enabled: boolean;
  alerts_since: string | null;
  last_alerted_at: string | null;
  created_at: string;
};
/** M3.10 (D-134 T3, T6): how often alerts come; recommendations in YTP and by email. */
export type AlertFrequency = "instant" | "daily";
export type JobAlertSettings = {
  email_enabled: boolean;
  frequency: AlertFrequency;
  recommendations_enabled: boolean;
  recommendations_email: boolean;
};
export type SavedSearchList = {
  data: SavedSearch[];
  email_enabled: boolean;
  preferences: JobAlertSettings;
  limits: { saved: number; alerts: number; emails_per_day: number };
};

/** M3.10.3: opportunities recommended from the young person's own Talent Profile. */
export type RecommendationState = "off" | "no_profile" | "incomplete" | "ready";
export type RecommendedOpportunity = OpportunitySummary & { reason: string };
export type RecommendationsResponse = { state: RecommendationState; data: RecommendedOpportunity[] };

/** M3.10.1: how a member hears about new applications; M3.10.4: unread counts for the header. */
export type NoticeMode = "instant" | "daily";
export type NoticePreference = { mode: NoticeMode; covers: "all_postings" | "my_postings" };
export type UnreadCounts = Record<NotificationWorkspace, number>;

/** M3.9.3 interviews (D-128 J6). */
export type InterviewMode = "in_person" | "video" | "phone";
export type InterviewStatus = "proposed" | "accepted" | "change_requested" | "cancelled" | "replaced";
export type Interview = {
  id: string;
  starts_at: string;
  duration_minutes: number;
  mode: InterviewMode;
  location: string | null;
  video_link: string | null;
  note: string | null;
  status: InterviewStatus;
  applicant_message: string | null;
  responded_at: string | null;
  cancel_reason: string | null;
  cancelled_by: "organisation" | "automatic" | null;
  created_at: string;
};
