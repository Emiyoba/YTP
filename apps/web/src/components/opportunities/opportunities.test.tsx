import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { OpportunitySummary } from "@/lib/auth/types";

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

const { OpportunityCard } = await import("./opportunity-card");
const { SaveButton } = await import("./save-button");
const { OpportunitySearchForm } = await import("./search-form");
const { apiQuery, pageQuery, payText, placeText } = await import("@/lib/opportunities");
const { closingState, isClosingSoon, isNew, postedText } = await import("@/lib/opportunity-time");
const { CopyLinkButton } = await import("./copy-link-button");

const opportunity = (over: Partial<OpportunitySummary> = {}): OpportunitySummary => ({
  id: "j1",
  type: "job",
  title: "Solar technician",
  status: "open",
  organisation: { id: "o1", name: "Copperbelt Solar Ltd", logo_url: null, verified_at: "2026-12-01T08:00:00Z", location: "Kitwe" },
  province: "Copperbelt",
  town: "Kitwe",
  work_arrangement: "on_site",
  employment_type: "full_time",
  experience_level: "entry",
  is_paid: null,
  pay: { min: 6000, max: 8000, period: "month" },
  duration_weeks: null,
  openings: 2,
  closes_at: "2027-01-15T21:59:59Z",
  closing_date: "2027-01-15",
  published_at: "2026-12-03T08:00:00Z",
  ...over,
});

beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

describe("Opportunity listing (M3.4)", () => {
  it("shows the organisation, labels, place, pay, openings, when it was posted and the time left", () => {
    vi.useFakeTimers({ now: new Date("2027-01-10T08:00:00Z"), toFake: ["Date"] });
    render(<OpportunityCard opportunity={opportunity({ published_at: "2027-01-09T08:00:00Z" })} />);
    expect(screen.getByRole("link")).toHaveAttribute("href", "/opportunities/j1");
    expect(screen.getByText(/· Verified/)).toBeInTheDocument();
    expect(screen.getByText("New")).toBeInTheDocument();
    expect(screen.getByText("Closing soon")).toBeInTheDocument();
    expect(screen.getByText("On-site · Kitwe, Copperbelt · Full-time")).toBeInTheDocument();
    expect(screen.getByText("ZMW 6,000–8,000 per month · 2 openings")).toBeInTheDocument();
    expect(screen.getByText("Closes in 6 days · 15 Jan 2027")).toBeInTheDocument();
    expect(screen.getByText("Posted yesterday")).toBeInTheDocument();
    vi.useRealTimers();
  });

  it("marks closed postings and unpaid internships plainly", () => {
    vi.useFakeTimers({ now: new Date("2027-02-10T08:00:00Z"), toFake: ["Date"] });
    render(<OpportunityCard opportunity={opportunity({ type: "internship", status: "closed", is_paid: false, pay: null, organisation: { ...opportunity().organisation, verified_at: null } })} />);
    expect(screen.getByText("Closed")).toBeInTheDocument();
    expect(screen.getByText("Unpaid")).toBeInTheDocument();
    expect(screen.getByText("Closed 15 Jan 2027")).toBeInTheDocument();
    expect(screen.queryByText("New")).not.toBeInTheDocument();
    expect(screen.queryByText(/Verified/)).not.toBeInTheDocument();
    vi.useRealTimers();
  });

  it("counts down in days, then hours, then today with minutes", () => {
    const closes = "2027-01-15T21:59:59Z"; // 23:59:59 in Lusaka
    expect(closingState(closes, new Date("2027-01-01T08:00:00Z")).text).toBe("Closes in 15 days · 15 Jan 2027");
    expect(closingState(closes, new Date("2027-01-14T08:00:00Z"))).toEqual({ open: true, urgent: true, text: "Closes in 1 day 13 hours" });
    expect(closingState(closes, new Date("2027-01-15T18:30:00Z")).text).toBe("Closes today at 23:59 (in 3 hours 29 minutes)");
    expect(closingState(closes, new Date("2027-01-15T21:59:30Z")).text).toBe("Closes today at 23:59 (in 1 minute)");
    expect(closingState(closes, new Date("2027-01-16T08:00:00Z"))).toEqual({ open: false, urgent: false, text: "Closed 15 Jan 2027" });
    expect(postedText("2027-01-15T06:00:00Z", new Date("2027-01-15T20:00:00Z"))).toBe("Posted today");
    expect(postedText("2026-12-01T06:00:00Z", new Date("2027-01-15T20:00:00Z"))).toBe("Posted 1 Dec 2026");
    expect(isNew("2027-01-13T09:00:00Z", new Date("2027-01-15T08:00:00Z"))).toBe(true);
    expect(isClosingSoon(closes, new Date("2027-01-01T08:00:00Z"))).toBe(false);
  });

  it("copies the opportunity's link for sharing", async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, "clipboard", { value: { writeText }, configurable: true });
    render(<CopyLinkButton path="/opportunities/j1" title="Solar technician" />);
    fireEvent.click(screen.getByRole("button", { name: /Copy link/ }));
    await waitFor(() => expect(writeText).toHaveBeenCalledWith(`${window.location.origin}/opportunities/j1`));
    expect(await screen.findByText(/Link copied/)).toBeInTheDocument();
  });

  it("builds queries: remote is a province choice on the form", () => {
    expect(apiQuery({ q: " solar ", province: "remote", page: undefined })).toBe("?q=solar&remote=1");
    expect(pageQuery({ province: "remote", page: "2" })).toBe("?province=remote&page=2");
    expect(payText({ type: "internship", is_paid: true, pay: null })).toBe("Paid");
    expect(placeText({ work_arrangement: "remote", town: null, province: null })).toBe("Remote");
  });

  it("the search form keeps the current choices and works as a plain GET form", () => {
    render(<OpportunitySearchForm values={{ q: "solar", type: "internship", closing_soon: "1" }} filters={{ provinces: [{ id: "p1", name: "Lusaka" }], industries: [] }} />);
    const form = screen.getByRole("search", { name: "Search opportunities" });
    expect(form).toHaveAttribute("method", "get");
    expect(screen.getByLabelText("Search")).toHaveValue("solar");
    expect(screen.getByLabelText("Type")).toHaveValue("internship");
    expect(screen.getByLabelText("Closing within 7 days")).toBeChecked();
    expect(screen.getByLabelText("Sort by")).toHaveValue("");
    expect(screen.getByRole("option", { name: "Closing soonest" })).toBeInTheDocument();
    expect(screen.getByRole("option", { name: "Remote only" })).toBeInTheDocument();
  });
});

describe("SaveButton (M3.4)", () => {
  it("saves and unsaves privately", async () => {
    api.put.mockResolvedValue({});
    api.delete.mockResolvedValue({});
    render(<SaveButton postingId="j1" title="Solar technician" initialSaved={false} />);
    fireEvent.click(screen.getByRole("button", { name: /Save/ }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/saved-opportunities/j1"));
    expect(await screen.findByText("Saved to your list. Only you can see it.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Saved/ })).toHaveAttribute("aria-pressed", "true");
    fireEvent.click(screen.getByRole("button", { name: /Saved/ }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/saved-opportunities/j1"));
  });
});
