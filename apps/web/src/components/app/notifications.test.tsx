import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { NotificationEntry, NotificationsResponse } from "@/lib/auth/types";

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() };
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: {
    get: (...a: unknown[]) => api.get(...a),
    post: (...a: unknown[]) => api.post(...a),
    put: (...a: unknown[]) => api.put(...a),
    patch: (...a: unknown[]) => api.patch(...a),
    delete: (...a: unknown[]) => api.delete(...a),
  },
}));

const { ApiError } = await import("@/lib/api-client");
const { NotificationList, NotificationsPanel } = await import("./notifications");
const { safeNotificationLink } = await import("@/lib/notification-links");

beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

const entry = (over: Partial<NotificationEntry> = {}): NotificationEntry => ({
  id: "n1",
  kind: "application_status_changed",
  title: "Update on your application for Solar technician",
  body: "Your application for Solar technician at Copperbelt Solar Ltd has been shortlisted.",
  link: "/app/talent/jobs/applications/a1",
  read: false,
  created_at: "2026-12-04T08:00:00Z",
  ...over,
});

const response = (data: NotificationEntry[], over: Partial<NotificationsResponse> = {}): NotificationsResponse => ({
  data,
  unread: data.filter((n) => !n.read).length,
  meta: { current_page: 1, last_page: 1, total: data.length },
  ...over,
});

describe("NotificationList (M3.8)", () => {
  it("shows an empty state", () => {
    render(<NotificationList workspace="talent" initial={response([])} basePath="/app/talent/notifications" />);
    expect(screen.getByText("No notifications yet")).toBeInTheDocument();
    expect(screen.getByRole("status")).toHaveTextContent("No unread notifications");
    expect(screen.queryByRole("button", { name: "Mark all as read" })).toBeNull();
  });

  it("lists notices with links into YTP and marks one read", async () => {
    api.post.mockResolvedValue({ data: { id: "n1", read: true } });
    render(
      <NotificationList
        workspace="talent"
        initial={response([entry(), entry({ id: "n2", title: "Invited", link: "https://evil.example/x", read: true })])}
        basePath="/app/talent/notifications"
      />,
    );
    const list = screen.getByRole("list", { name: "Notifications" });
    expect(within(list).getByRole("link", { name: /Solar technician/ })).toHaveAttribute("href", "/app/talent/jobs/applications/a1");
    expect(within(list).queryByRole("link", { name: "Invited" })).toBeNull();
    expect(screen.getByRole("status")).toHaveTextContent("1 unread notification");

    fireEvent.click(screen.getByRole("button", { name: "Mark as read: Update on your application for Solar technician" }));
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("No unread notifications"));
    expect(api.post).toHaveBeenCalledWith("/me/notifications/n1/read");
    expect(screen.queryByText("New")).toBeNull();
  });

  it("marks the whole workspace read, and reports failures", async () => {
    api.post.mockRejectedValueOnce(new ApiError(429, "Too many"));
    render(<NotificationList workspace="employer" initial={response([entry(), entry({ id: "n2" })])} basePath="/app/employer/notifications" />);
    fireEvent.click(screen.getByRole("button", { name: "Mark all as read" }));
    expect(await screen.findByText(/Too many attempts/)).toBeInTheDocument();

    api.post.mockResolvedValueOnce({ data: { marked: 2 } });
    fireEvent.click(screen.getByRole("button", { name: "Mark all as read" }));
    expect(await screen.findByText("All notifications are marked as read.")).toBeInTheDocument();
    expect(api.post).toHaveBeenLastCalledWith("/me/notifications/read-all", { workspace: "employer" });
  });

  it("pages older notices", () => {
    render(
      <NotificationList
        workspace="talent"
        initial={response([entry()], { meta: { current_page: 2, last_page: 3, total: 45 } })}
        basePath="/app/talent/notifications"
      />,
    );
    const nav = screen.getByRole("navigation", { name: "Notification pages" });
    expect(within(nav).getByRole("link", { name: "Newer" })).toHaveAttribute("href", "/app/talent/notifications?page=1");
    expect(within(nav).getByRole("link", { name: "Older" })).toHaveAttribute("href", "/app/talent/notifications?page=3");
  });
});

describe("NotificationsPanel and links", () => {
  it("shows the unread count and the latest three", () => {
    render(
      <NotificationsPanel
        data={response([entry(), entry({ id: "2", title: "B" }), entry({ id: "3", title: "C", read: true }), entry({ id: "4", title: "D" })], { unread: 3 })}
        href="/app/talent/notifications"
      />,
    );
    expect(screen.getByRole("link", { name: "See all (3 unread)" })).toHaveAttribute("href", "/app/talent/notifications");
    expect(within(screen.getByRole("list", { name: "Latest notifications" })).getAllByRole("listitem")).toHaveLength(3);
  });

  it("follows only links inside the workspaces and to one posting's page", () => {
    expect(safeNotificationLink("/app/employer/organisations/o1/postings/p1")).toBe("/app/employer/organisations/o1/postings/p1");
    expect(safeNotificationLink("/opportunities/9f1c2d3e-0000-4000-8000-000000000001")).toBe("/opportunities/9f1c2d3e-0000-4000-8000-000000000001");
    // M7.8b: a plain fragment opens a section of a workspace page.
    expect(safeNotificationLink("/app/mentorship/m/m1#messages")).toBe("/app/mentorship/m/m1#messages");
    for (const bad of [
      "https://x.example", "//x.example", "/app/../admin", "/app/x?y=1", "javascript:alert(1)", null,
      "/opportunities", "/opportunities/", "/opportunities/p1/apply", "/opportunities/../app", "/opportunities/p1?x=1", "/opportunities//x.example",
      "/app/x#", "/app/x#a/b", "/app/x#a#b", "/app/x#javascript:alert(1)", "/opportunities/p1#x",
    ]) {
      expect(safeNotificationLink(bad)).toBeNull();
    }
  });
});
