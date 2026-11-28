import { render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { SiteFooter } from "@/components/site/site-footer";
import { SiteHeader } from "@/components/site/site-header";

import AboutPage from "./about/page";
import ForgotPasswordPage from "./forgot-password/page";
import LearningPage from "./learning/page";
import MarketplacePage from "./marketplace/page";
import MentorshipPage from "./mentorship/page";
import OpportunitiesPage from "./opportunities/page";
import EntryPage from "./page";

describe("entry page", () => {
  it("is a simple way in: tagline, Log in and Register", () => {
    render(<EntryPage />);
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("Your Talent. Your Opportunities. Your Future.");
    expect(screen.getByRole("link", { name: "Log in" })).toHaveAttribute("href", "/login");
    expect(screen.getByRole("link", { name: "Create an account" })).toHaveAttribute("href", "/register");
  });

  it("does not contain placeholder statistics or testimonials", () => {
    const { container } = render(<EntryPage />);
    expect(container.textContent).not.toMatch(/testimonial|\d[\d,]*\+\s|\d+%\s+of/i);
  });
});

describe("unlinked Phase A information pages (kept, D-024)", () => {
  it.each([
    ["About", AboutPage, /About the Youth Talent Portal/],
    ["Opportunities", OpportunitiesPage, /Find your next opportunity/],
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
  it("header shows the brand and only account links (no content navigation)", () => {
    render(<SiteHeader />);
    expect(screen.getAllByText("Youth Talent Portal").length).toBeGreaterThan(0);
    const nav = screen.getByRole("navigation", { name: "Account" });
    expect(within(nav).getAllByRole("link").map((a) => a.getAttribute("href"))).toEqual(["/login", "/register"]);
    for (const label of ["About", "Opportunities", "Marketplace", "Mentorship", "Learning Centre"]) {
      expect(screen.queryByRole("link", { name: label })).not.toBeInTheDocument();
    }
  });

  it("footer states IAZ ownership", () => {
    render(<SiteFooter />);
    expect(screen.getByText(/owned and operated by the Interns Association of Zambia \(IAZ\)/)).toBeInTheDocument();
  });
});
