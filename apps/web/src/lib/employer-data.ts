/** Server-side reads for the Employer workspace (M3, D-102). Server Components only. */
import { adminGet } from "@/lib/auth/admin-data";
import type { ApplicantListEntry, ApplicantReview, MembersResponse, MyOrganisationInvitation, NoticePreference, Organisation, Posting, PostingSummary, TalentSearchResult, VerificationOverview } from "@/lib/auth/types";

export const getOrganisations = () => adminGet<{ data: Organisation[]; limit: number }>("/employer/organisations");

export const getOrganisation = (id: string) => adminGet<{ data: Organisation }>(`/employer/organisations/${encodeURIComponent(id)}`);

/** M3.10.1: how the signed-in member hears about new applications. */
export const getNoticePreference = (id: string) => adminGet<{ data: NoticePreference }>(`/employer/organisations/${encodeURIComponent(id)}/notice-preference`);

export const getMembers = (id: string) => adminGet<MembersResponse>(`/employer/organisations/${encodeURIComponent(id)}/members`);

export const getMyInvitations = () => adminGet<{ data: MyOrganisationInvitation[]; can_accept: boolean }>("/me/organisation-invitations");

export const getVerification = (id: string) => adminGet<{ data: VerificationOverview }>(`/employer/organisations/${encodeURIComponent(id)}/verification`);

export const getPostings = (id: string) =>
  adminGet<{ data: PostingSummary[]; can_publish: boolean; limit: number }>(`/employer/organisations/${encodeURIComponent(id)}/postings`);

export const getPosting = (id: string, postingId: string) =>
  adminGet<{ data: Posting; can_publish: boolean }>(
    `/employer/organisations/${encodeURIComponent(id)}/postings/${encodeURIComponent(postingId)}`,
  );

/** `status` filters the list (U7a); the counts are always for every status. */
export const getApplicants = (id: string, postingId: string, status?: string) =>
  adminGet<{ data: ApplicantListEntry[]; posting: { id: string; title: string; status: string }; counts: Record<string, number> }>(
    `/employer/organisations/${encodeURIComponent(id)}/postings/${encodeURIComponent(postingId)}/applications${status ? `?status=${encodeURIComponent(status)}` : ""}`,
  );

export const getApplicant = (id: string, postingId: string, applicationId: string) =>
  adminGet<{ data: ApplicantReview }>(
    `/employer/organisations/${encodeURIComponent(id)}/postings/${encodeURIComponent(postingId)}/applications/${encodeURIComponent(applicationId)}`,
  );
export const searchTalent = (id: string, qs: string) =>
  adminGet<TalentSearchResult>(`/employer/organisations/${encodeURIComponent(id)}/talent${qs}`);

/** Applications still waiting for the organisation: sent, or under review (U7a, D-220). */
export const WAITING_STATUSES = ["submitted", "under_review"] as const;

export type OrganisationCounts = {
  /** Postings open to applicants now. */
  open: number;
  /** Drafts not yet published. */
  drafts: number;
  /** Applications sent or under review, on the postings this person may manage; null when one could not be read. */
  waiting: number | null;
};

/**
 * U7a (D-220): the counts on an organisation's Overview and on the Employer overview, from existing endpoints
 * only: the postings list, then each managed posting's application counts. Reading them changes nothing.
 * Null when the postings cannot be read.
 */
export async function getOrganisationCounts(id: string): Promise<OrganisationCounts | null> {
  const postings = await getPostings(id);
  if (postings.status !== "ok") return null;
  const list = postings.data.data;
  const withApplications = list.filter((p) => p.can_manage && p.status !== "draft");
  const counts = await Promise.all(withApplications.map((p) => getApplicants(id, p.id)));
  const waiting = counts.every((c) => c.status === "ok")
    ? counts.reduce((sum, c) => sum + (c.status === "ok" ? WAITING_STATUSES.reduce((n, s) => n + Number(c.data.counts[s] ?? 0), 0) : 0), 0)
    : null;
  return { open: list.filter((p) => p.status === "published").length, drafts: list.filter((p) => p.status === "draft").length, waiting };
}
