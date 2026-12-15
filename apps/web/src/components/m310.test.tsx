import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { JobAlertSettings, RecommendedOpportunity } from "@/lib/auth/types";

import { navigation } from "../../vitest.setup";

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
const goTo = vi.fn();
vi.mock("@/lib/navigation", () => ({ goTo: (...a: unknown[]) => goTo(...a) }));

const { ApiError } = await import("@/lib/api-client");
const { AlertSettings } = await import("./talent/job-alerts-manager");
const { RecommendedOpportunities } = await import("./talent/recommended-opportunities");
const { NoticePreferenceForm } = await import("./employer/notice-preference");
const { NotificationBell, noticeWorkspace, noticesChanged, unreadLabel } = await import("./app/notification-bell");

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
});

const settings = (over: Partial<JobAlertSettings> = {}): JobAlertSettings => ({
  email_enabled: true,
  frequency: "instant",
  recommendations_enabled: true,
  recommendations_email: false,
  ...over,
});

const recommended = (over: Partial<RecommendedOpportunity> = {}): RecommendedOpportunity => ({
  id: "p1",
  type: "job",
  title: "Solar installer",
  status: "open",
  organisation: { id: "o1", name: "Copperbelt Solar Ltd", logo_url: null, verified_at: "2026-12-01T00:00:00Z", location: "Kitwe" },
  province: "Copperbelt",
  town: "Kitwe",
  work_arrangement: "on_site",
  employment_type: "full_time",
  experience_level: "entry",
  is_paid: true,
  pay: null,
  duration_weeks: null,
  openings: 1,
  closes_at: "2027-01-07T21:59:59Z",
  closing_date: "2027-01-07",
  published_at: "2026-12-08T08:00:00Z",
  reason: "Matches your skill: Solar installation · Copperbelt",
  ...over,
});

describe("AlertSettings (M3.10, D-134 T3, T4, T6)", () => {
  it("says what each choice means and sends only the change", () => {
    const onChange = vi.fn();
    render(<AlertSettings settings={settings()} emailsPerDay={10} busy={false} onChange={onChange} />);
    expect(screen.getByText(/Straight away: as soon as a matching opportunity is published/)).toBeInTheDocument();
    expect(screen.getByText("At most 10 emails a day; any more are shown in YTP at once and emailed together the next morning.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Straight away" })).toHaveAttribute("aria-pressed", "true");
    expect(screen.getByText("Recommendations come in your notifications on YTP only, until you ask for emails.")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Once a day" }));
    expect(onChange).toHaveBeenLastCalledWith({ frequency: "daily" }, "You will get one summary each morning.");
    fireEvent.click(screen.getByRole("button", { name: "Email me recommendations" }));
    expect(onChange).toHaveBeenLastCalledWith({ recommendations_email: true }, "Recommendation emails are on.");
    fireEvent.click(screen.getByRole("button", { name: "Turn recommendations off" }));
    expect(onChange).toHaveBeenLastCalledWith({ recommendations_enabled: false }, "Recommendations are off.");
  });

  it("hides recommendation emails while recommendations are off, and shows once a day", () => {
    render(<AlertSettings settings={settings({ frequency: "daily", recommendations_enabled: false, email_enabled: false })} emailsPerDay={10} busy={false} onChange={vi.fn()} />);
    expect(screen.getByText("Once a day: one summary each morning at 07:30.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Email me recommendations" })).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Turn job alert emails on" })).toBeInTheDocument();
    expect(screen.getByText("Off: YTP does not suggest opportunities from your Talent Profile.")).toBeInTheDocument();
  });
});

describe("RecommendedOpportunities (M3.10.3)", () => {
  it("lists matches with their reason", () => {
    render(<RecommendedOpportunities result={{ state: "ready", data: [recommended()] }} />);
    const list = screen.getByRole("list", { name: "Recommended opportunities" });
    expect(list).toHaveTextContent("Solar installer");
    expect(list).toHaveTextContent("Matches your skill: Solar installation · Copperbelt");
    expect(screen.getByRole("link", { name: /Solar installer/ })).toHaveAttribute("href", "/opportunities/p1");
  });

  it.each([
    ["no_profile", "Create your Talent Profile to get recommendations", "/app/talent/profile"],
    ["incomplete", "Add a little more to your profile", "/app/talent/profile"],
    ["off", "Recommendations are off", "/app/talent/jobs/alerts"],
  ] as const)("explains the %s state and where to act", (state, title, href) => {
    render(<RecommendedOpportunities result={{ state, data: [] }} />);
    expect(screen.getByText(title)).toBeInTheDocument();
    expect(screen.getAllByRole("link").at(-1)).toHaveAttribute("href", href);
  });

  it("says when there are no matches yet", () => {
    render(<RecommendedOpportunities result={{ state: "ready", data: [] }} />);
    expect(screen.getByText("No matches right now")).toBeInTheDocument();
  });

  it("shows only the best few on the Talent overview, with a link to the rest (U4)", () => {
    const data = ["a", "b", "c"].map((id) => recommended({ id, title: `Role ${id}` }));
    render(<RecommendedOpportunities result={{ state: "ready", data }} limit={2} moreHref="/app/talent/jobs" />);
    expect(within(screen.getByRole("list", { name: "Recommended opportunities" })).getAllByRole("listitem")).toHaveLength(2);
    expect(screen.getByRole("link", { name: "See all 3 recommendations" })).toHaveAttribute("href", "/app/talent/jobs");
  });

  it("has no see-all link when everything fits", () => {
    render(<RecommendedOpportunities result={{ state: "ready", data: [recommended()] }} limit={2} moreHref="/app/talent/jobs" />);
    expect(screen.queryByRole("link", { name: /^See all/ })).not.toBeInTheDocument();
  });
});

describe("NoticePreferenceForm (M3.10.1)", () => {
  it("switches between each application and one summary a day", async () => {
    api.put.mockResolvedValue({ data: { mode: "daily", covers: "my_postings" } });
    render(<NoticePreferenceForm organisationId="o1" initial={{ mode: "instant", covers: "my_postings" }} />);
    expect(screen.getByText(/You are told straight away, in your notifications and by email, when someone applies to the postings you created/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Each application" })).toHaveAttribute("aria-pressed", "true");
    fireEvent.click(screen.getByRole("button", { name: "One summary a day" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/employer/organisations/o1/notice-preference", { mode: "daily" }));
    expect(await screen.findByText("You will get one summary each morning at 07:00.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "One summary a day" })).toHaveAttribute("aria-pressed", "true");
  });
});

describe("NotificationBell (M3.10.4, D-134 T7)", () => {
  const both = [
    { slug: "talent" as const, name: "Talent" },
    { slug: "employer" as const, name: "Employer" },
  ];

  it("picks the workspace from the page, or the first the person has", () => {
    expect(noticeWorkspace("/app/employer/organisations/1", both)).toBe("employer");
    expect(noticeWorkspace("/app/account", both)).toBe("talent");
    expect(noticeWorkspace("/app/admin", [{ slug: "admin", name: "Admin" }])).toBeNull();
    // M7.8a: mentorship pages show the mentorship list, for anyone signed in.
    expect(noticeWorkspace("/app/mentorship/sessions/1", both)).toBe("mentorship");
    expect(noticeWorkspace("/app/mentor", [{ slug: "mentor", name: "Mentor" }])).toBe("mentorship");
    expect(noticeWorkspace("/app/talent/mentorship", both)).toBe("mentorship");
    expect(noticeWorkspace("/app/mentorships-elsewhere", both)).toBe("talent");
    expect(unreadLabel(0)).toBe("Notifications, none unread");
    expect(unreadLabel(1)).toBe("Notifications, 1 unread");
    expect(unreadLabel(4)).toBe("Notifications, 4 unread");
  });

  it("shows the unread count for the current workspace and links to its list", async () => {
    navigation.pathname = "/app/employer";
    api.get.mockResolvedValue({ data: { talent: 2, employer: 3 } });
    render(<NotificationBell workspaces={both} />);
    const link = await screen.findByRole("link", { name: "Notifications, 3 unread" });
    expect(link).toHaveAttribute("href", "/app/employer/notifications");
    expect(api.get).toHaveBeenCalledWith("/me/notifications/unread");
  });

  it("recounts as soon as a notice is marked read, without waiting for the minute", async () => {
    navigation.pathname = "/app/mentorship";
    api.get.mockResolvedValueOnce({ data: { talent: 0, employer: 0, mentorship: 1 } }).mockResolvedValue({ data: { talent: 0, employer: 0, mentorship: 0 } });
    render(<NotificationBell workspaces={both} />);
    await screen.findByRole("link", { name: "Notifications, 1 unread" });
    act(() => noticesChanged());
    expect(await screen.findByRole("link", { name: "Notifications, none unread" })).toBeVisible();
    expect(api.get).toHaveBeenCalledTimes(2);
  });

  it("sends a person suspended while the page is open to sign-in with the reason", async () => {
    navigation.pathname = "/app/talent";
    goTo.mockReset();
    api.get.mockRejectedValue(new ApiError(403, "This account is suspended.", undefined, "account_suspended"));
    render(<NotificationBell workspaces={both} />);
    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/login?reason=suspended"));
  });

  it("stays quiet on other errors", async () => {
    navigation.pathname = "/app/talent";
    goTo.mockReset();
    api.get.mockRejectedValue(new ApiError(500, "Server error"));
    render(<NotificationBell workspaces={both} />);
    expect(await screen.findByRole("link", { name: "Notifications, none unread" })).toBeVisible();
    await waitFor(() => expect(api.get).toHaveBeenCalled());
    expect(goTo).not.toHaveBeenCalled();
  });

  it("is absent for people without a talent or employer workspace", () => {
    const { container } = render(<NotificationBell workspaces={[{ slug: "admin", name: "Admin" }]} />);
    expect(container).toBeEmptyDOMElement();
    expect(api.get).not.toHaveBeenCalled();
  });
});
