import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { Interview, Posting, SavedSearch } from "@/lib/auth/types";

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

const { ApiError } = await import("@/lib/api-client");
const { SaveSearchForm } = await import("./opportunities/save-search-form");
const { JobAlertsManager } = await import("./talent/job-alerts-manager");
const { RepostActions } = await import("./employer/repost-actions");
const { InterviewPanel, MyInterview } = await import("./applications/interviews");
const { UnsubscribeButton } = await import("./opportunities/unsubscribe-button");

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
});

const search = (over: Partial<SavedSearch> = {}): SavedSearch => ({
  id: "s1",
  name: "Solar jobs",
  filters: { q: "solar" },
  alerts_enabled: false,
  alerts_since: null,
  last_alerted_at: null,
  created_at: "2026-12-07T08:00:00Z",
  ...over,
});

const posting = (over: Partial<Posting> = {}): Posting =>
  ({
    id: "j1",
    type: "job",
    title: "Solar technician",
    status: "published",
    closing_date: "2027-01-15",
    published_at: "2026-12-07T08:00:00Z",
    created_by: "Owner",
    can_manage: true,
    updated_at: "2026-12-07T08:00:00Z",
    moderation_status: "visible",
    closed_at: null,
    closed_reason: null,
    reopened_at: null,
    reopen_refusal: null,
    revisions: [],
    skills: [],
    missing: [],
    ...over,
  }) as Posting;

const interview = (over: Partial<Interview> = {}): Interview => ({
  id: "i1",
  starts_at: "2099-12-15T08:30:00Z",
  duration_minutes: 45,
  mode: "video",
  location: null,
  video_link: "https://meet.example.com/abc",
  note: null,
  status: "proposed",
  applicant_message: null,
  responded_at: null,
  cancel_reason: null,
  cancelled_by: null,
  created_at: "2026-12-07T08:00:00Z",
  ...over,
});

describe("SaveSearchForm (M3.9.1)", () => {
  it("saves the search with alerts off unless the box is ticked", async () => {
    api.post.mockResolvedValue({ data: search() });
    render(<SaveSearchForm filters={{ q: "solar" }} defaultName="solar" />);
    fireEvent.click(screen.getByRole("button", { name: "Save this search" }));
    const form = screen.getByRole("form", { name: "Save the current search" });
    fireEvent.click(within(form).getByLabelText(/Send me new matches/));
    fireEvent.click(within(form).getByRole("button", { name: "Save" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/saved-searches", { name: "solar", filters: { q: "solar" }, alerts_enabled: true }));
    expect(await screen.findByText(/You will hear about new matches straight away/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Manage job alerts" })).toHaveAttribute("href", "/app/talent/jobs/alerts");
  });

  it("shows the limit message from the API", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { name: ["You can keep at most 10 saved searches. Delete one first."] }));
    render(<SaveSearchForm filters={{}} defaultName="All opportunities" />);
    fireEvent.click(screen.getByRole("button", { name: "Save this search" }));
    fireEvent.click(screen.getByRole("button", { name: "Save" }));
    expect(await screen.findByText("You can keep at most 10 saved searches. Delete one first.")).toBeInTheDocument();
  });
});

describe("JobAlertsManager (M3.9.1)", () => {
  const initial = { data: [search(), search({ id: "s2", name: "Internships", filters: { type: "internship" }, alerts_enabled: true, alerts_since: "2026-12-01T00:00:00Z" })], email_enabled: true,
    preferences: { email_enabled: true, frequency: "daily" as const, recommendations_enabled: true, recommendations_email: false },
    limits: { saved: 10, alerts: 5, emails_per_day: 10 },
  };

  it("turns alerts on, renames, deletes and switches email", async () => {
    api.patch.mockResolvedValueOnce({ data: search({ alerts_enabled: true, alerts_since: "2026-12-07T08:00:00Z" }) });
    render(<JobAlertsManager initial={initial} names={{ provinces: [], industries: [] }} />);
    expect(screen.getByText("2 of 10 saved; alerts on for 1 of at most 5.", { exact: false })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Open search Solar jobs" })).toHaveAttribute("href", "/opportunities?q=solar");

    fireEvent.click(screen.getByRole("button", { name: "Turn alerts on for Solar jobs" }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith("/me/saved-searches/s1", { alerts_enabled: true }));
    expect(await screen.findByText("Alerts turned on. New matches will come once a day.")).toBeInTheDocument();

    api.patch.mockResolvedValueOnce({ data: search({ name: "Solar work", alerts_enabled: true }) });
    fireEvent.click(screen.getByRole("button", { name: "Rename Solar jobs" }));
    const form = screen.getByRole("form", { name: "Rename Solar jobs" });
    fireEvent.change(within(form).getByLabelText("New name"), { target: { value: "Solar work" } });
    fireEvent.click(within(form).getByRole("button", { name: "Save name" }));
    expect(await screen.findByRole("heading", { name: "Solar work" })).toBeInTheDocument();

    api.delete.mockResolvedValue({});
    fireEvent.click(screen.getByRole("button", { name: "Delete Internships" }));
    await waitFor(() => expect(screen.queryByRole("heading", { name: "Internships" })).not.toBeInTheDocument());

    api.put.mockResolvedValue({ preferences: { ...initial.preferences, email_enabled: false } });
    fireEvent.click(screen.getByRole("button", { name: "Turn job alert emails off" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/job-alerts/preferences", { email_enabled: false }));
    expect(await screen.findByRole("button", { name: "Turn job alert emails on" })).toBeInTheDocument();
  });
});

describe("UnsubscribeButton (M3.9.1)", () => {
  it("turns emails off with the token from the link", async () => {
    api.post.mockResolvedValue({});
    render(<UnsubscribeButton token={"t".repeat(48)} />);
    fireEvent.click(screen.getByRole("button", { name: "Stop job alert emails" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/job-alerts/unsubscribe", { token: "t".repeat(48) }));
    expect(await screen.findByText("Job alert and recommendation emails are off.")).toBeInTheDocument();
  });
});

describe("RepostActions (M3.9.2)", () => {
  it("extends an open posting and copies it into a new draft", async () => {
    api.post.mockResolvedValueOnce({ data: posting() });
    render(<RepostActions organisationId="o1" posting={posting()} />);
    const form = screen.getByRole("form", { name: "Extend the closing date" });
    fireEvent.change(within(form).getByLabelText("New closing date"), { target: { value: "2027-02-01" } });
    fireEvent.click(within(form).getByRole("button", { name: "Extend" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/postings/j1/extend", { closing_date: "2027-02-01" }));
    expect(navigation.router.refresh).toHaveBeenCalled();

    api.post.mockResolvedValueOnce({ data: posting({ id: "j2", status: "draft" }) });
    fireEvent.click(screen.getByRole("button", { name: "Copy into a new draft" }));
    await waitFor(() => expect(navigation.router.push).toHaveBeenCalledWith("/app/employer/organisations/o1/postings/j2"));
  });

  it("offers reopening only when allowed, and explains why not", () => {
    const { rerender } = render(<RepostActions organisationId="o1" posting={posting({ status: "closed", closed_reason: "by_hand" })} />);
    expect(screen.getByRole("form", { name: "Reopen this posting" })).toBeInTheDocument();
    rerender(<RepostActions organisationId="o1" posting={posting({ status: "closed", reopen_refusal: "A posting can be reopened only once. Copy this posting to advertise it again." })} />);
    expect(screen.queryByRole("form", { name: "Reopen this posting" })).not.toBeInTheDocument();
    expect(screen.getByText(/reopened only once/)).toBeInTheDocument();
    rerender(<RepostActions organisationId="o1" posting={posting({ status: "closed", moderation_status: "removed", reopen_refusal: "Removed." })} />);
    expect(screen.queryByRole("button", { name: "Copy into a new draft" })).not.toBeInTheDocument();
    rerender(<RepostActions organisationId="o1" posting={posting({ can_manage: false })} />);
    expect(screen.queryByRole("heading", { name: "Advertise again" })).not.toBeInTheDocument();
  });
});

describe("InterviewPanel and MyInterview (M3.9.3)", () => {
  it("lets the organisation propose an interview for a shortlisted application", async () => {
    api.post.mockResolvedValue({ data: interview() });
    render(<InterviewPanel base="/employer/x/applications/a1" status="shortlisted" interviews={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "Propose an interview" }));
    const form = screen.getByRole("form", { name: "Interview proposal" });
    // Two weeks ahead, inside the form's range (today to 180 days); a fixed date expired on 2026-12-16.
    const day = new Date(Date.now() + 14 * 86_400_000).toISOString().slice(0, 10);
    fireEvent.change(within(form).getByLabelText("Date"), { target: { value: day } });
    fireEvent.change(within(form).getByLabelText("Time (Lusaka)"), { target: { value: "10:30" } });
    fireEvent.click(within(form).getByLabelText("In person"));
    fireEvent.change(within(form).getByLabelText("Place"), { target: { value: "Plot 12, Kitwe" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the proposal" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/employer/x/applications/a1/interviews", {
        date: day, time: "10:30", duration_minutes: 30, mode: "in_person", location: "Plot 12, Kitwe", video_link: null, note: null,
      }),
    );
  });

  it("shows nothing before shortlisting, and cancels with a reason", async () => {
    const { container, rerender } = render(<InterviewPanel base="/b" status="submitted" interviews={[]} />);
    expect(container).toBeEmptyDOMElement();
    api.post.mockResolvedValue({ data: interview({ status: "cancelled" }) });
    rerender(<InterviewPanel base="/b" status="shortlisted" interviews={[interview({ status: "change_requested", applicant_message: "Afternoons please." })]} />);
    expect(screen.getByText("The applicant's message: Afternoons please.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Cancel the interview" }));
    const form = screen.getByRole("form", { name: "Interview cancellation" });
    fireEvent.change(within(form).getByLabelText(/Reason/), { target: { value: "Filled." } });
    fireEvent.click(within(form).getByRole("button", { name: "Cancel the interview" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/b/interviews/i1/cancel", { reason: "Filled." }));
  });

  it("lets the applicant accept or ask for another time", async () => {
    api.post.mockResolvedValue({ data: interview({ status: "accepted" }) });
    render(<MyInterview applicationId="a1" interviews={[interview()]} />);
    expect(screen.getByText(/15 December 2099, 10:30 to 11:15/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Video call link" })).toHaveAttribute("href", "https://meet.example.com/abc");
    fireEvent.click(screen.getByRole("button", { name: "Accept" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/applications/a1/interviews/i1/answer", { answer: "accept" }));

    fireEvent.click(screen.getByRole("button", { name: "Ask for another time" }));
    const form = screen.getByRole("form", { name: "Request for another interview time" });
    fireEvent.change(within(form).getByLabelText("Which days or times suit you better?"), { target: { value: "Any afternoon." } });
    fireEvent.click(within(form).getByRole("button", { name: "Send" }));
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith("/me/applications/a1/interviews/i1/answer", { answer: "another_time", message: "Any afternoon." }));
  });
});
