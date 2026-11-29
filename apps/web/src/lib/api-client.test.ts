import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError, apiRequest, describeError } from "./api-client";

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });

function clearCookies() {
  document.cookie.split("; ").forEach((c) => {
    const name = c.split("=")[0];
    if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
  });
}

describe("apiRequest (Sanctum SPA client)", () => {
  beforeEach(() => {
    vi.stubEnv("NEXT_PUBLIC_API_URL", "http://localhost:8000/api/v1");
    clearCookies();
  });
  afterEach(() => vi.unstubAllEnvs());

  it("fetches the CSRF cookie before the first mutating request and sends it as X-XSRF-TOKEN", async () => {
    const fetchMock = vi.fn(async (url: string) => {
      if (url.endsWith("/sanctum/csrf-cookie")) {
        document.cookie = "XSRF-TOKEN=abc%3D123; path=/";
        return new Response(null, { status: 204 });
      }
      return json({ ok: true });
    });

    await apiRequest("POST", "/auth/login", { email: "a@b.c" }, fetchMock as unknown as typeof fetch);

    expect(fetchMock.mock.calls[0][0]).toBe("http://localhost:8000/sanctum/csrf-cookie");
    const [url, init] = fetchMock.mock.calls[1] as unknown as [string, RequestInit];
    expect(url).toBe("http://localhost:8000/api/v1/auth/login");
    expect(init.credentials).toBe("include");
    expect((init.headers as Record<string, string>)["X-XSRF-TOKEN"]).toBe("abc=123");
  });

  it("does not fetch a CSRF cookie or send the header for GET requests", async () => {
    const fetchMock = vi.fn(async () => json({ user: {} }));
    await apiRequest("GET", "/me", undefined, fetchMock as unknown as typeof fetch);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const init = (fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1];
    expect((init.headers as Record<string, string>)["X-XSRF-TOKEN"]).toBeUndefined();
    expect(init.credentials).toBe("include");
  });

  it("refreshes the CSRF token and retries once on 419", async () => {
    document.cookie = "XSRF-TOKEN=stale; path=/";
    let attempts = 0;
    const fetchMock = vi.fn(async (url: string) => {
      if (url.endsWith("/sanctum/csrf-cookie")) {
        document.cookie = "XSRF-TOKEN=fresh; path=/";
        return new Response(null, { status: 204 });
      }
      attempts++;
      return attempts === 1 ? json({ message: "CSRF token mismatch." }, 419) : json({ ok: true });
    });

    await expect(apiRequest("POST", "/auth/logout", {}, fetchMock as unknown as typeof fetch)).resolves.toEqual({ ok: true });
    expect(attempts).toBe(2);
  });

  it("turns validation errors into an ApiError with field messages", async () => {
    document.cookie = "XSRF-TOKEN=t; path=/";
    const fetchMock = vi.fn(async () =>
      json({ message: "Invalid.", errors: { email: ["These credentials do not match our records."] } }, 422),
    );

    const error = (await apiRequest("POST", "/auth/login", {}, fetchMock as unknown as typeof fetch).catch((e: unknown) => e)) as InstanceType<typeof ApiError>;
    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(422);
    expect(error.field("email")).toBe("These credentials do not match our records.");
  });

  it("keeps retry_at from a rate-limited response (review limit, P6)", async () => {
    document.cookie = "XSRF-TOKEN=t; path=/";
    const fetchMock = vi.fn(async () =>
      json({ message: "You can request up to 10 reviews in any 24 hours.", retry_at: "2026-12-01T09:30:00Z" }, 429),
    );

    const error = (await apiRequest("POST", "/me/talent/skills/s1/appeal", {}, fetchMock as unknown as typeof fetch).catch((e: unknown) => e)) as InstanceType<typeof ApiError>;
    expect(error.status).toBe(429);
    expect(error.retryAt).toBe("2026-12-01T09:30:00Z");

    const plain = (await apiRequest("POST", "/auth/login", {}, (async () => json({ message: "Too many." }, 429)) as unknown as typeof fetch).catch((e: unknown) => e)) as InstanceType<typeof ApiError>;
    expect(plain.retryAt).toBeUndefined();
  });

  it("returns undefined for 204 responses", async () => {
    document.cookie = "XSRF-TOKEN=t; path=/";
    const fetchMock = vi.fn(async () => new Response(null, { status: 204 }));
    await expect(apiRequest("POST", "/auth/logout", {}, fetchMock as unknown as typeof fetch)).resolves.toBeUndefined();
  });
});

describe("describeError", () => {
  it("gives friendly messages for rate limits, server errors and network failures", () => {
    expect(describeError(new ApiError(429, "Too Many Attempts."))).toMatch(/Too many attempts/);
    expect(describeError(new ApiError(500, "Server Error"))).toMatch(/went wrong/);
    expect(describeError(new TypeError("fetch failed"))).toMatch(/Could not reach the server/);
  });
});
