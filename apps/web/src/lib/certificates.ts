/** M8.8 certificates and records of completion (M8_8_PLAN, D-253). Types, labels and small helpers; safe in client code. */

export type CertificateKind = "certificate" | "record";
export type CertificateStatus = "valid" | "revoked" | "replaced";

/** The holder's own certificate (L12). */
export type Certificate = {
  id: string;
  kind: CertificateKind;
  reference: string;
  status: CertificateStatus;
  holder_name: string | null;
  course_title: string;
  version_no: number;
  provider_name: string;
  issued_at: string;
  verify_url: string;
  revoked_at: string | null;
  revocation_reason: string | null;
  appeal: { text: string; appealed_at: string | null; outcome: "kept" | "restored" | null; reason: string | null; decided_at: string | null } | null;
  can_appeal: boolean;
  on_profile: boolean;
  enrolment_id: string | null;
};

/** L6: what the public page shows. */
export type CertificateCheck =
  | { reference: string; available: false }
  | {
      reference: string;
      available: true;
      kind: CertificateKind;
      holder_name: string;
      course_title: string;
      version_no: number;
      provider_name: string;
      issued_on: string;
      status: CertificateStatus;
      revoked_on: string | null;
      replaced_by: string | null;
    };

/** Staff views (L10, L11). */
export type AdminCertificateRow = {
  id: string;
  kind: CertificateKind;
  reference: string;
  status: CertificateStatus;
  holder_name: string | null;
  course_title: string;
  version_no: number;
  provider_name: string;
  issued_at: string;
  revoked_at: string | null;
  appealed_at: string | null;
};
export type AdminCertificate = AdminCertificateRow & {
  revocation_reason: string | null;
  revoked_by: string | null;
  appeal: { text: string; appealed_at: string | null; outcome: "kept" | "restored" | null; reason: string | null; decided_by: string | null; decided_at: string | null } | null;
  replaces: { id: string; reference: string } | null;
  replaced_by: { id: string; reference: string } | null;
  events: { event: string; reason: string | null; at: string; by_me: boolean }[];
  can_decide: boolean;
};

export const API_CERTIFICATES = "/learning/certificates";
export const API_ADMIN_CERTIFICATES = "/admin/learning/certificates";
export const certificatePdfPath = (id: string) => `${API_CERTIFICATES}/${id}/pdf`;
export const verifyHref = (reference: string) => `/certificates/verify/${encodeURIComponent(reference)}`;
export const adminCertificateHref = (id: string) => `/app/admin/learning/certificates/${id}`;

export const KIND_LABEL: Record<CertificateKind, string> = { certificate: "Certificate of completion", record: "Record of completion" };
export const KIND_SHORT: Record<CertificateKind, string> = { certificate: "certificate", record: "record of completion" };
export const STATUS_LABEL: Record<CertificateStatus, string> = { valid: "Valid", revoked: "Revoked", replaced: "Replaced" };

/** X16: fixed wording until legal advice (M8_8_PLAN §8). Shown with every certificate and record. */
export const NOT_ACCREDITATION = "This is not an accreditation, licence or recognised qualification.";

/** L3: the name rule, as the server checks it. */
export const NAME_RULE = "Use 2 to 120 letters, spaces, hyphens, apostrophes or full stops.";
export function nameProblem(name: string): string | null {
  const n = name.trim().replace(/\s+/g, " ");
  return n.length >= 2 && n.length <= 120 && /^\p{L}[\p{L} .'’-]*$/u.test(n) ? null : NAME_RULE;
}

export const EVENT_LABEL: Record<string, string> = {
  issued: "Issued",
  revoked: "Revoked",
  appealed: "Appealed by the holder",
  appeal_kept: "Appeal decided: kept revoked",
  restored: "Appeal decided: restored",
  reissued: "Reissued with a new reference",
  added_to_profile: "Added to the holder's profile",
  removed_from_profile: "Removed from the holder's profile",
};

export function formatDay(iso: string): string {
  return new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "Africa/Lusaka" });
}

/** L6: the public check, from the server page. Unknown references and refusals read the same. */
export const REFERENCE_PATTERN = /^[A-Za-z0-9 -]{1,40}$/;
