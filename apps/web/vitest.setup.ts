import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach, vi } from "vitest";

afterEach(() => {
  cleanup();
  navigation.reset();
});

/**
 * next/navigation is not available outside the Next.js runtime. Tests can set
 * the path and query string and inspect router calls through `navigation`.
 */
export const navigation = {
  pathname: "/",
  search: "",
  router: { push: vi.fn(), replace: vi.fn(), refresh: vi.fn(), back: vi.fn(), prefetch: vi.fn() },
  reset() {
    this.pathname = "/";
    this.search = "";
    Object.values(this.router).forEach((fn) => fn.mockReset());
  },
};

vi.mock("next/navigation", () => ({
  usePathname: () => navigation.pathname,
  useSearchParams: () => new URLSearchParams(navigation.search),
  useRouter: () => navigation.router,
  redirect: vi.fn(),
  notFound: vi.fn(),
}));
