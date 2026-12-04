/** Server-side reads for the Talent workspace. Server Components only. */
import { adminGet } from "@/lib/auth/admin-data";
import type {
  CertificationRecord,
  Completeness,
  ConsentEntry,
  CountryOption,
  CvContent,
  CvSeries,
  CvsResponse,
  DocumentsResponse,
  EducationRecord,
  ExperienceRecord,
  LinkRecord,
  OwnerAppealsResponse,
  PrivacyState,
  MyProfileView,
  MyRegistryAccess,
  MyTalentInvitation,
  ProjectRecord,
  RefereeRecord,
  ReferenceOption,
  TalentLanguageEntry,
  TalentProfile,
  TalentSkillEntry,
} from "@/lib/auth/types";

export const getTalentProfile = () =>
  adminGet<{ profile: TalentProfile | null; completeness: Completeness }>("/me/talent-profile");

export const getPrivacy = () => adminGet<PrivacyState>("/me/privacy");

export const getConsents = () => adminGet<{ data: ConsentEntry[] }>("/me/consents");

export const getReference = (list: "industries" | "provinces" | "languages") =>
  adminGet<{ data: ReferenceOption[] }>(`/reference/${list}`);

export const getCountries = () => adminGet<{ data: CountryOption[] }>("/reference/countries");

export const getEducation = () => adminGet<{ data: EducationRecord[]; limit: number }>("/me/talent/education");

export const getExperiences = () => adminGet<{ data: ExperienceRecord[]; limit: number }>("/me/talent/experiences");

export const getProjects = () => adminGet<{ data: ProjectRecord[]; limit: number }>("/me/talent/projects");

export const getLinks = () => adminGet<{ data: LinkRecord[]; limit: number }>("/me/talent/links");

export const getCertifications = () =>
  adminGet<{ data: CertificationRecord[]; limit: number }>("/me/talent/certifications");

export const getSkills = () =>
  adminGet<{ data: TalentSkillEntry[]; limit: number; top_limit: number }>("/me/talent/skills");

export const getProfileLanguages = () => adminGet<{ data: TalentLanguageEntry[]; limit: number }>("/me/talent/languages");

/** The owner's own reviews (checkpoint 4.3 P6b). */
export const getOwnerAppeals = () => adminGet<OwnerAppealsResponse>("/me/moderation/appeals");
export const getModerationSummary = () => adminGet<{ data: { unseen: number } }>("/me/moderation/summary");

/** M2 Stage 6: the owner's private documents, quota and scanner availability (D-088). */
export const getDocuments = () => adminGet<DocumentsResponse>("/me/documents");

/** M2 Stage 7: the owner's CVs and the primary CV (D-094). */
export const getCvs = () => adminGet<CvsResponse>("/me/cvs");

export const getCv = (id: string) => adminGet<{ data: CvSeries }>(`/me/cvs/${encodeURIComponent(id)}`);

export const getCvPreview = (id: string) => adminGet<{ data: CvContent }>(`/me/cvs/${encodeURIComponent(id)}/preview`);

/** M2 Stage 7.6: the owner's referees (D-096). */
export const getReferees = () => adminGet<{ data: RefereeRecord[]; limit: number }>("/me/talent/referees");

/** M2 Stage 8.3: who has accessed my profile or documents (role, time, reason; D-091, D-098). */
export const getMyRegistryAccess = () =>
  adminGet<{ data: MyRegistryAccess[]; meta: { current_page: number; last_page: number; total: number } }>("/me/registry-access");

/* M3.7: organisations that opened the profile, and invitations to apply. */
export const getMyProfileViews = () =>
  adminGet<{ data: MyProfileView[]; meta: { current_page: number; last_page: number; total: number } }>("/me/profile-views");

export const getMyTalentInvitations = () => adminGet<{ data: MyTalentInvitation[] }>("/me/talent-invitations");
