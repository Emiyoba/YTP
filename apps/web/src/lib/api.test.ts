import { afterEach, describe, expect, it, vi } from "vitest";

import { DEFAULT_API_URL, getApiHealth, publicApiBaseUrl, serverApiBaseUrl } from "./api";

const jsonResponse = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });

describe("API base URLs", () => {
  afterEach(() => vi.unstubAllEnvs());

  it("defaults to the local API", () => {
    vi.stubEnv("NEXT_PUBLIC_API_URL", "");
    vi.stubEnv("API_INTERNAL_URL", "");
    expect(publicApiBaseUrl()).toBe(DEFAULT_API_URL);
    expect(serverApiBaseUrl()).toBe(DEFAULT_API_URL);
  });

  it("uses the internal URL on the server when set, without trailing slashes", () => {
    vi.stubEnv("NEXT_PUBLIC_API_URL", "http://localhost:8000/api/v1/");
    vi.stubEnv("API_INTERNAL_URL", "http://nginx/api/v1/");
    expect(publicApiBaseUrl()).toBe("http://localhost:8000/api/v1");
    expect(serverApiBaseUrl()).toBe("http://nginx/api/v1");
  });
});

describe("getApiHealth", () => {
  const healthy = {
    status: "ok",
    service: "ytp-api",
    version: "0.1.0",
    timestamp: "2026-11-28T00:00:00Z",
    checks: { app: { status: "ok" }, database: { status: "ok", latency_ms: 2 } },
  };

  it("calls /health on the given base URL without caching", async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse(healthy));
    const result = await getApiHealth(fetchMock, "http://api.test/api/v1");

    expect(fetchMock).toHaveBeenCalledWith(
      "http://api.test/api/v1/health",
      expect.objectContaining({ cache: "no-store" }),
    );
    expect(result).toMatchObject({ reachable: true, status: "ok", version: "0.1.0" });
  });

  it("reads a 503 degraded body as reachable but degraded", async () => {
    const body = { ...healthy, status: "degraded", checks: { redis: { status: "fail" } } };
    const result = await getApiHealth(vi.fn().mockResolvedValue(jsonResponse(body, 503)), "x");
    expect(result).toMatchObject({ reachable: true, status: "degraded" });
  });

  it("reports unreachable on network errors, without throwing", async () => {
    const result = await getApiHealth(vi.fn().mockRejectedValue(new TypeError("fetch failed")), "x");
    expect(result).toEqual({ reachable: false, error: "Could not connect" });
  });

  it("reports unreachable on unexpected status or body", async () => {
    expect(await getApiHealth(vi.fn().mockResolvedValue(jsonResponse({}, 500)), "x")).toEqual({
      reachable: false,
      error: "HTTP 500",
    });
    expect(await getApiHealth(vi.fn().mockResolvedValue(jsonResponse({ hello: 1 })), "x")).toEqual({
      reachable: false,
      error: "Unexpected response",
    });
  });
});
