import { render, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ApiHealth } from "@/lib/api";

const getApiHealth = vi.fn<() => Promise<ApiHealth>>();

vi.mock("next/server", () => ({ connection: vi.fn().mockResolvedValue(undefined) }));
vi.mock("@/lib/api", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api")>()),
  getApiHealth: () => getApiHealth(),
}));

const { ApiStatus } = await import("./api-status");

describe("ApiStatus", () => {
  beforeEach(() => getApiHealth.mockReset());

  it("lists each dependency when the API is operational", async () => {
    getApiHealth.mockResolvedValue({
      reachable: true,
      status: "ok",
      version: "0.1.0",
      timestamp: "2026-11-28T00:00:00Z",
      checks: { app: { status: "ok" }, database: { status: "ok" }, storage: { status: "ok" } },
    });

    render(await ApiStatus());

    expect(screen.getByText("Operational")).toBeInTheDocument();
    expect(screen.getByText("Database (PostgreSQL)")).toBeInTheDocument();
    expect(screen.getByText("File storage (S3 / MinIO)")).toBeInTheDocument();
    expect(screen.getAllByText("OK")).toHaveLength(3);
  });

  it("marks failing dependencies when degraded", async () => {
    getApiHealth.mockResolvedValue({
      reachable: true,
      status: "degraded",
      version: null,
      timestamp: null,
      checks: { database: { status: "ok" }, redis: { status: "fail" } },
    });

    render(await ApiStatus());

    expect(screen.getByText("Degraded")).toBeInTheDocument();
    expect(screen.getByText("Failing")).toBeInTheDocument();
  });

  it("says so honestly when the API cannot be reached", async () => {
    getApiHealth.mockResolvedValue({ reachable: false, error: "Could not connect" });

    render(await ApiStatus());

    expect(screen.getByText("API unreachable")).toBeInTheDocument();
    expect(screen.getByText(/Could not connect/)).toBeInTheDocument();
  });
});
