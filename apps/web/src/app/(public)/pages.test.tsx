import { render, screen, within } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("next/navigation", () => ({ usePathname: () => "/opportunities" }));

import { HomeContent, LatestSection, type LatestOpportunities } from "@/components/site/home";
import type { OpportunitySummary } from "@/lib/auth/types";

import { SiteFooter } from "@/components/site/site-footer";
import { SiteHeader } from "@/components/site/site-header";

import AboutPage from "./about/page";
import ForgotPasswordPage from "./forgot-password/page";
import LearningPage from "./learning/page";
import MarketplacePage from "./marketplace/page";
import MentorshipPage from "./mentorship/page";

const job = (id: string, title: string): OpportunitySummary => ({
  id,
  title,
  type: "job",
  status: "open",
  organisation: { id: "o1", name: "Copperbelt Solar", verified_at: "2026-12-01T00:00:00Z", logo_url: null } as unknown as OpportunitySummary["organisation"],
  province: "Copperbelt",
  town: "Kitwe",
  work_arrangement: "on_site",
  employment_type: "full_time",
  experience_level: null,
  is_paid: true,
  pay: null,
  duration_weeks: null,
  openings: 1,
  closes_at: null,
  closing_date: null,
  published_at: "2026-12-14T00:00:00Z",
});

const Home = ({ latest }: { latest: LatestOpportunities }) => <HomeContent latest={<LatestSection latest={latest} />} />;

describe("home page (U8)", () => {
  it("has the tagline, a job search that goes to /opportunities, Log in and Create an account", () => {
    render(<Home latest={{ status: "ok", items: [], total: 0 }} />);
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("Your Talent. Your Opportunities. Your Future.");
    const search = screen.getByRole("search", { name: "Find opportunities" });
    expect(search).toHaveAttribute("action", "/opportunities");
    expect(within(search).getByRole("searchbox", { name: "Job title, skill or keyword" })).toHaveAttribute("name", "q");
    expect(screen.getByRole("link", { name: "Log in" })).toHaveAttribute("href", "/login");
    expect(screen.getByRole("link", { name: "Create an account" })).toHaveAttribute("href", "/register");
  });

  it("shows the real latest opportunities and the real total", () => {
    render(<Home latest={{ status: "ok", items: [job("a", "Solar technician"), job("b", "Accounts clerk")], total: 7 }} />);
    const list = screen.getByRole("list", { name: "Latest opportunities" });
    expect(within(list).getAllByRole("listitem")).toHaveLength(2);
    expect(within(list).getByRole("link", { name: /Solar technician/ })).toHaveAttribute("href", "/opportunities/a");
    expect(screen.getByText("7 open opportunities right now")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "See all opportunities" })).toHaveAttribute("href", "/opportunities");
  });

  it("says so honestly when there are none, or when they could not load", () => {
    const { unmount } = render(<Home latest={{ status: "ok", items: [], total: 0 }} />);
    expect(screen.getByText(/There are no open opportunities right now/)).toBeInTheDocument();
    expect(screen.queryByRole("list", { name: "Latest opportunities" })).toBeNull();
    unmount();
    render(<Home latest={{ status: "error" }} />);
    expect(screen.getByText(/could not be loaded/)).toBeInTheDocument();
  });

  it("offers three pathways and no invented statistics or testimonials", () => {
    const { container } = render(<Home latest={{ status: "ok", items: [], total: 0 }} />);
    for (const name of ["Find work", "Find a mentor", "For employers"]) expect(screen.getByRole("heading", { level: 3, name })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "How mentorship works" })).toHaveAttribute("href", "/mentorship");
    expect(container.textContent).not.toMatch(/testimonial|\d[\d,]*\+\s|\d+%\s+of/i);
  });
});

describe("Phase A information pages", () => {
  it.each([
    ["About", AboutPage, /About the Youth Talent Portal/],
    ["Marketplace", MarketplacePage, /Earn from your skills/],
    ["Mentorship", MentorshipPage, /Learn from people who have done it/],
    ["Learning Centre", LearningPage, /Build job-ready skills/],
  ] as const)("%s page still renders", (_name, Page, heading) => {
    render(<Page />);
    expect(screen.getAllByText(heading).length).toBeGreaterThan(0);
  });
});

describe("password page", () => {
  it("forgot-password page offers the reset form", () => {
    render(<ForgotPasswordPage />);
    expect(screen.getByRole("heading", { name: "Forgot your password?" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Send reset link" })).toBeEnabled();
  });
});

describe("site chrome", () => {
  it("header shows the brand, the site links (U8) and the account links", () => {
    render(<SiteHeader />);
    expect(screen.getAllByText("Youth Talent Portal").length).toBeGreaterThan(0);
    const nav = screen.getByRole("navigation", { name: "Account" });
    expect(within(nav).getAllByRole("link").map((a) => a.getAttribute("href"))).toEqual(["/login", "/register"]);
    const site = screen.getByRole("navigation", { name: "Site", hidden: true });
    expect(within(site).getAllByRole("link", { hidden: true }).map((a) => a.getAttribute("href"))).toEqual(["/opportunities", "/mentorship", "/learning", "/about"]);
    expect(within(site).getByRole("link", { name: "Opportunities", hidden: true })).toHaveAttribute("aria-current", "page");
    expect(within(site).getByRole("link", { name: /Learning/, hidden: true })).toHaveTextContent("Coming soon");
    expect(screen.queryByRole("link", { name: "Marketplace", hidden: true })).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Menu" })).toBeInTheDocument();
  });

  it("footer states Miotech ownership", () => {
    render(<SiteFooter />);
    expect(screen.getByText(/owned and operated by Miotech IT Solutions/)).toBeInTheDocument();
  });
});
