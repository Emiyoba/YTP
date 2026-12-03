/** Server-side reads for the Employer workspace (M3, D-102). Server Components only. */
import { adminGet } from "@/lib/auth/admin-data";
import type { MembersResponse, MyOrganisationInvitation, Organisation, VerificationOverview } from "@/lib/auth/types";

export const getOrganisations = () => adminGet<{ data: Organisation[]; limit: number }>("/employer/organisations");

export const getOrganisation = (id: string) => adminGet<{ data: Organisation }>(`/employer/organisations/${encodeURIComponent(id)}`);

export const getMembers = (id: string) => adminGet<MembersResponse>(`/employer/organisations/${encodeURIComponent(id)}/members`);

export const getMyInvitations = () => adminGet<{ data: MyOrganisationInvitation[]; can_accept: boolean }>("/me/organisation-invitations");

export const getVerification = (id: string) => adminGet<{ data: VerificationOverview }>(`/employer/organisations/${encodeURIComponent(id)}/verification`);
