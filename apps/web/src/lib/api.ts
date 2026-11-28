/**
 * YTP API configuration and minimal client helpers.
 *
 * Two base URLs exist because the browser and the Next.js server reach the API
 * differently:
 *  - NEXT_PUBLIC_API_URL  browser-visible (e.g. http://localhost:8000/api/v1).
 *                         Inlined into client JS at build time: never a secret.
 *  - API_INTERNAL_URL     server-only (e.g. http://nginx/api/v1 inside Docker,
 *                         where "localhost" is the web container itself).
 *                         Falls back to the public URL when unset.
 *
 * The generated, typed API client arrives with M1 (packages/api-client).
 */

export const DEFAULT_API_URL = "http://localhost:8000/api/v1";

function trimSlash(url: string): string {
  return url.replace(/\/+$/, "");
}

/** API base URL for code that may run in the browser. */
export function publicApiBaseUrl(): string {
  return trimSlash(process.env.NEXT_PUBLIC_API_URL || DEFAULT_API_URL);
}

/** API base URL for server-side code (server components, route handlers). */
export function serverApiBaseUrl(): string {
  return trimSlash(process.env.API_INTERNAL_URL || publicApiBaseUrl());
}

export type CheckStatus = "ok" | "fail";

export type ApiHealth =
  | {
      reachable: true;
      status: "ok" | "degraded";
      version: string | null;
      timestamp: string | null;
      checks: Record<string, { status: CheckStatus; latency_ms?: number }>;
    }
  | { reachable: false; error: string };

/**
 * Calls GET /health. Never throws: an unreachable or malformed API is reported
 * as `{ reachable: false }` so pages can render an honest status.
 */
export async function getApiHealth(
  fetchImpl: typeof fetch = fetch,
  baseUrl: string = serverApiBaseUrl(),
  timeoutMs = 5000,
): Promise<ApiHealth> {
  try {
    const res = await fetchImpl(`${baseUrl}/health`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
      signal: AbortSignal.timeout(timeoutMs),
    });

    // 503 still carries a JSON body describing which dependency failed.
    if (!res.ok && res.status !== 503) {
      return { reachable: false, error: `HTTP ${res.status}` };
    }

    const body: unknown = await res.json();
    if (!isHealthBody(body)) {
      return { reachable: false, error: "Unexpected response" };
    }

    return {
      reachable: true,
      status: body.status,
      version: typeof body.version === "string" ? body.version : null,
      timestamp: typeof body.timestamp === "string" ? body.timestamp : null,
      checks: body.checks,
    };
  } catch (error) {
    const name = error instanceof Error ? error.name : "Error";
    return {
      reachable: false,
      error: name === "TimeoutError" ? "Timed out" : "Could not connect",
    };
  }
}

function isHealthBody(body: unknown): body is {
  status: "ok" | "degraded";
  version?: unknown;
  timestamp?: unknown;
  checks: Record<string, { status: CheckStatus; latency_ms?: number }>;
} {
  if (typeof body !== "object" || body === null) return false;
  const b = body as Record<string, unknown>;
  return (
    (b.status === "ok" || b.status === "degraded") &&
    typeof b.checks === "object" &&
    b.checks !== null
  );
}
