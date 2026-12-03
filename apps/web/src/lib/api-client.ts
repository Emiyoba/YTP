"use client";

/**
 * Browser-side API client for the YTP API (Sanctum SPA authentication).
 *
 * - Sends cookies (`credentials: "include"`): the session cookie is httpOnly
 *   and never readable by this code.
 * - Before a state-changing request it makes sure Sanctum's XSRF-TOKEN cookie
 *   exists and echoes it in the X-XSRF-TOKEN header (CSRF protection).
 * - Retries once on 419 (expired CSRF token).
 */
import { publicApiBaseUrl } from "@/lib/api";

export type FieldErrors = Record<string, string[]>;

export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
    readonly errors: FieldErrors = {},
    readonly code?: string,
    /** ISO time after which a rate-limited request may be retried (for example the review limit, rule 7). */
    readonly retryAt?: string,
  ) {
    super(message);
    this.name = "ApiError";
  }

  /** First validation message for a field, if any. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

type Method = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

function apiOrigin(): string {
  return new URL(publicApiBaseUrl()).origin;
}

export async function ensureCsrfCookie(fetchImpl: typeof fetch = fetch): Promise<void> {
  await fetchImpl(`${apiOrigin()}/sanctum/csrf-cookie`, { credentials: "include" });
}

export async function apiRequest<T = unknown>(
  method: Method,
  path: string,
  body?: unknown,
  fetchImpl: typeof fetch = fetch,
): Promise<T> {
  const mutating = method !== "GET";

  const send = async (): Promise<Response> => {
    if (mutating && !readCookie("XSRF-TOKEN")) await ensureCsrfCookie(fetchImpl);
    const headers: Record<string, string> = { Accept: "application/json" };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    const token = readCookie("XSRF-TOKEN");
    if (mutating && token) headers["X-XSRF-TOKEN"] = token;

    return fetchImpl(`${publicApiBaseUrl()}${path}`, {
      method,
      headers,
      credentials: "include",
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  };

  let res = await send();
  if (res.status === 419 && mutating) {
    await ensureCsrfCookie(fetchImpl);
    res = await send();
  }

  if (res.status === 204) return undefined as T;

  const data = (await res.json().catch(() => ({}))) as Record<string, unknown>;
  if (!res.ok) {
    throw new ApiError(
      res.status,
      typeof data.message === "string" ? data.message : `Request failed (${res.status})`,
      (data.errors as FieldErrors | undefined) ?? {},
      typeof data.code === "string" ? data.code : undefined,
      typeof data.retry_at === "string" ? data.retry_at : undefined,
    );
  }
  return data as T;
}

export const api = {
  get: <T>(path: string) => apiRequest<T>("GET", path),
  post: <T>(path: string, body?: unknown) => apiRequest<T>("POST", path, body ?? {}),
  put: <T>(path: string, body?: unknown) => apiRequest<T>("PUT", path, body ?? {}),
  patch: <T>(path: string, body?: unknown) => apiRequest<T>("PATCH", path, body ?? {}),
  delete: <T>(path: string, body?: unknown) => apiRequest<T>("DELETE", path, body),
};

/** Friendly message for unexpected failures (network down, server error). */
export function describeError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 429) return "Too many attempts. Please wait a minute and try again.";
    if (error.status >= 500) return "Something went wrong on our side. Please try again.";
    return error.message;
  }
  return "Could not reach the server. Check your connection and try again.";
}
