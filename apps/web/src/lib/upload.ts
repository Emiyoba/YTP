"use client";

/**
 * File upload to the YTP API with progress (M2 Stage 6.4, D-088).
 *
 * Uses XMLHttpRequest because fetch cannot report upload progress. Like the
 * JSON client it sends cookies and Sanctum's XSRF token, and retries once on 419.
 * The browser's declared content type is irrelevant: the API checks the file
 * itself (extension, detected type and signature must agree).
 */
import { ApiError, ensureCsrfCookie, type FieldErrors } from "@/lib/api-client";
import { publicApiBaseUrl } from "@/lib/api";

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

type Sent = { status: number; body: Record<string, unknown> };

function send(path: string, field: string, file: File, onProgress?: (percent: number) => void, extra: Record<string, string> = {}): Promise<Sent> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", `${publicApiBaseUrl()}${path}`);
    xhr.withCredentials = true;
    xhr.setRequestHeader("Accept", "application/json");
    const token = readCookie("XSRF-TOKEN");
    if (token) xhr.setRequestHeader("X-XSRF-TOKEN", token);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable && onProgress) onProgress(Math.min(100, Math.round((event.loaded / event.total) * 100)));
    };
    xhr.onload = () => {
      let body: Record<string, unknown> = {};
      try {
        body = xhr.responseText ? (JSON.parse(xhr.responseText) as Record<string, unknown>) : {};
      } catch {
        body = {};
      }
      resolve({ status: xhr.status, body });
    };
    xhr.onerror = () => reject(new TypeError("Network error"));
    const form = new FormData();
    for (const [name, value] of Object.entries(extra)) form.append(name, value);
    form.append(field, file);
    xhr.send(form);
  });
}

/** Uploads `file` as multipart field `field`; resolves with the JSON body, or throws ApiError. */
export async function uploadFile<T = unknown>(
  path: string,
  file: File,
  { field = "file", onProgress, extra = {} }: { field?: string; onProgress?: (percent: number) => void; extra?: Record<string, string> } = {},
): Promise<T> {
  if (!readCookie("XSRF-TOKEN")) await ensureCsrfCookie();
  let res = await send(path, field, file, onProgress, extra);
  if (res.status === 419) {
    await ensureCsrfCookie();
    res = await send(path, field, file, onProgress, extra);
  }
  if (res.status < 200 || res.status >= 300) {
    const message =
      res.status === 413
        ? "The file must be 5 MB or smaller."
        : typeof res.body.message === "string"
          ? res.body.message
          : `Request failed (${res.status})`;
    throw new ApiError(res.status, message, (res.body.errors as FieldErrors | undefined) ?? {});
  }
  return res.body as T;
}
