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

export const getApplicants = (id: string, postingId: string) =>
  adminGet<{ data: ApplicantListEntry[]; posting: { id: string; title: string; status: string }; counts: Record<string, number> }>(
    `/employer/organisations/${encodeURIComponent(id)}/postings/${encodeURIComponent(postingId)}/applications`,
  );

export const getApplicant = (id: string, postingId: string, applicationId: string) =>
  adminGet<{ data: ApplicantReview }>(
    `/employer/organisations/${encodeURIComponent(id)}/postings/${encodeURIComponent(postingId)}/applications/${encodeURIComponent(applicationId)}`,
  );
export const searchTalent = (id: string, qs: string) =>
  adminGet<TalentSearchResult>(`/employer/organisations/${encodeURIComponent(id)}/talent${qs}`);
