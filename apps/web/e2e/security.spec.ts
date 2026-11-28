import { expect, test } from "@playwright/test";

import { API } from "./support";

/**
 * HTTP-level security checks against the real API (PHPUnit cannot test CSRF:
 * Laravel skips CSRF verification while running unit tests).
 */
const spa = { Accept: "application/json", Referer: "http://localhost:3000/", Origin: "http://localhost:3000" };

test.describe("API security (real HTTP)", () => {
  test("state-changing requests without a CSRF token are rejected", async ({ request }) => {
    const res = await request.post(`${API}/auth/login`, { headers: spa, data: { email: "x@e2e.ytp.test", password: "x" } });
    expect(res.status()).toBe(419);
  });

  test("a forged CSRF token is rejected", async ({ request }) => {
    await request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: spa });
    const res = await request.post(`${API}/auth/register`, {
      headers: { ...spa, "X-XSRF-TOKEN": "forged" },
      data: {},
    });
    expect(res.status()).toBe(419);
  });

  test("protected and admin endpoints refuse guests", async ({ request }) => {
    for (const path of ["/me", "/admin/users", "/admin/audit-logs"]) {
      expect((await request.get(`${API}${path}`, { headers: spa })).status(), path).toBe(401);
    }
  });

  test("CORS allows only the web app origin, with credentials", async ({ request }) => {
    const ok = await request.fetch(`${API}/me`, {
      method: "OPTIONS",
      headers: { Origin: "http://localhost:3000", "Access-Control-Request-Method": "GET" },
    });
    expect(ok.headers()["access-control-allow-origin"]).toBe("http://localhost:3000");
    expect(ok.headers()["access-control-allow-credentials"]).toBe("true");

    const evil = await request.fetch(`${API}/me`, {
      method: "OPTIONS",
      headers: { Origin: "https://evil.example", "Access-Control-Request-Method": "GET" },
    });
    // Laravel echoes its one configured origin, never the caller's: browsers block evil.example.
    expect(evil.headers()["access-control-allow-origin"]).not.toBe("https://evil.example");
    expect(evil.headers()["access-control-allow-origin"]).not.toBe("*");
  });

  test("session cookie is httpOnly and SameSite=Lax; the CSRF cookie is readable by the web app only", async ({ request }) => {
    const res = await request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: spa });
    const cookies = res.headersArray().filter((h) => h.name.toLowerCase() === "set-cookie").map((h) => h.value);
    const session = cookies.find((c) => c.startsWith("ytp_session="));
    const xsrf = cookies.find((c) => c.startsWith("XSRF-TOKEN="));

    expect(session).toMatch(/httponly/i);
    expect(session).toMatch(/samesite=lax/i);
    expect(xsrf).not.toMatch(/httponly/i);
    expect(xsrf).toMatch(/samesite=lax/i);
  });

  test("the login page cannot be framed and sends baseline security headers", async ({ request }) => {
    const res = await request.get("/login");
    expect(res.headers()["x-frame-options"]).toBe("DENY");
    expect(res.headers()["x-content-type-options"]).toBe("nosniff");
  });

  test("open redirects through ?next= are ignored", async ({ page }) => {
    await page.goto("/login?next=https://evil.example/");
    await expect(page.getByRole("button", { name: "Log in" })).toBeVisible();
    // Destination is validated client-side by safeNext(); see routing.test.ts.
    expect(page.url()).toContain("localhost:3000/login");
  });
});
