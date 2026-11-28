/** Server-side reads for the Talent workspace. Server Components only. */
import { adminGet } from "@/lib/auth/admin-data";
import type { Completeness, ConsentEntry, PrivacyState, ReferenceOption, TalentProfile } from "@/lib/auth/types";

export const getTalentProfile = () =>
  adminGet<{ profile: TalentProfile | null; completeness: Completeness }>("/me/talent-profile");

export const getPrivacy = () => adminGet<PrivacyState>("/me/privacy");

export const getConsents = () => adminGet<{ data: ConsentEntry[] }>("/me/consents");

export const getReference = (list: "industries" | "provinces" | "languages") =>
  adminGet<{ data: ReferenceOption[] }>(`/reference/${list}`);
