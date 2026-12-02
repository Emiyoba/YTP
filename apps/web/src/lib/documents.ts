"use client";

/**
 * Private documents (M2 Stage 6, D-038, D-088): status wording, limits and the
 * download action. Wording follows M2_PLAN §4: nothing is presented as ready
 * until it has passed the security check.
 */
import { api } from "@/lib/api-client";
import type { DocumentStatus, EvidenceRecordType } from "@/lib/auth/types";

export const ACCEPT = ".pdf,.jpg,.jpeg,.png";
export const MAX_FILE_BYTES = 5 * 1024 * 1024;
const ACCEPTED_EXTENSIONS = ["pdf", "jpg", "jpeg", "png"];

export const statusText: Record<DocumentStatus, { label: string; detail: string; tone: "neutral" | "ok" | "warning" | "error" }> = {
  pending: { label: "Checking for security…", detail: "You can use this file once the check is complete.", tone: "neutral" },
  clean: { label: "Ready", detail: "Passed the security check.", tone: "ok" },
  failed: { label: "Could not be checked", detail: "We could not check this file. Check it again or delete it.", tone: "warning" },
  infected: { label: "Removed", detail: "This file failed the security check and was removed.", tone: "error" },
};

export const recordTypeLabel: Record<EvidenceRecordType, string> = {
  education: "Education",
  certification: "Certification",
  experience: "Experience",
  project: "Project",
};

/** "1.2 MB", "340 KB". */
export function formatBytes(bytes: number): string {
  if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** A message when the file is clearly not acceptable, before uploading; the server checks again. */
export function precheck(file: File): string | null {
  const extension = file.name.includes(".") ? file.name.split(".").pop()!.toLowerCase() : "";
  if (!ACCEPTED_EXTENSIONS.includes(extension)) return "Choose a PDF, JPG or PNG file.";
  if (file.size === 0) return "The file is empty.";
  if (file.size > MAX_FILE_BYTES) return "The file must be 5 MB or smaller.";
  return null;
}

/**
 * Downloads a clean document: asks the API for a short-lived signed link (it
 * also needs this browser's session) and opens it; the API sends the file as an
 * attachment, so the page stays where it is.
 */
export async function downloadDocument(id: string, open: (url: string) => void = (url) => window.location.assign(url)): Promise<void> {
  const res = await api.post<{ data: { url: string; expires_at: string } }>(`/me/documents/${id}/download`);
  open(res.data.url);
}
