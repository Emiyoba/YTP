import { render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { SiteFooter } from "@/components/site/site-footer";
import { SiteHeader } from "@/components/site/site-header";

import AboutPage from "./about/page";
import LearningPage from "./learning/page";
import LoginPage from "./login/page";
import MarketplacePage from "./marketplace/page";
import MentorshipPage from "./mentorship/page";
import OpportunitiesPage from "./opportunities/page";
import HomePage from "./page";
import RegisterPage from "./register/page";

const pages = [
  ["Home", HomePage, /Your Talent\. Your Opportunities\. Your Future\./],
  ["About", AboutPage, /About the Youth Talent Portal/],
  ["Opportunities", OpportunitiesPage, /Find your next opportunity/],
  ["Marketplace", MarketplacePage, /Earn from your skills/],
  ["Mentorship", MentorshipPage, /Learn from people who have done it/],
  ["Learning Centre", LearningPage, /Build job-ready skills/],
  ["Login", LoginPage, /Log in/],
  ["Registration", RegisterPage, /Create your account/],
] as const;

describe("public pages", () => {
  it.each(pages)("%s page renders its main heading", (_name, Page, heading) => {
    render(<Page />);
    expect(screen.getAllByText(heading).length).toBeGreaterThan(0);
  });

  it.each([OpportunitiesPage, MarketplacePage, MentorshipPage, LearningPage])(
    "module page is clearly marked as not yet available",
    (Page) => {
      render(<Page />);
      expect(screen.getByText("Coming soon")).toBeInTheDocument();
      expect(screen.getByText(/is not open yet/)).toBeInTheDocument();
    },
  );

  it.each([
    ["login", LoginPage, "Log in"],
    ["register", RegisterPage, "Create account"],
  ] as const)("%s form is disabled until accounts launch", (_n, Page, button) => {
    render(<Page />);
    expect(screen.getByRole("button", { name: button })).toBeDisabled();
    expect(screen.getByRole("status")).toHaveTextContent(/Accounts are not open yet/);
  });

  it("does not contain placeholder statistics or testimonials", () => {
    const { container } = render(<HomePage />);
    expect(container.textContent).not.toMatch(/testimonial|\d[\d,]*\+\s|\d+%\s+of/i);
  });
});

describe("site chrome", () => {
  it("header shows the brand, main navigation and account links", () => {
    render(<SiteHeader />);
    expect(screen.getAllByText("Youth Talent Portal").length).toBeGreaterThan(0);
    expect(screen.getAllByText("Powered by IAZ").length).toBeGreaterThan(0);
    const nav = screen.getByRole("navigation", { name: "Main" });
    for (const label of ["Home", "About", "Opportunities", "Marketplace", "Mentorship", "Learning Centre"]) {
      expect(within(nav).getByRole("link", { name: label })).toBeInTheDocument();
    }
    expect(within(nav).getByRole("link", { name: "Home" })).toHaveAttribute("aria-current", "page");
    expect(screen.getByRole("link", { name: "Register" })).toHaveAttribute("href", "/register");
    expect(screen.getByRole("button", { name: "Open menu" })).toBeInTheDocument();
  });

  it("footer states IAZ ownership", () => {
    render(<SiteFooter />);
    expect(screen.getByText(/owned and operated by the Interns Association of Zambia \(IAZ\)/)).toBeInTheDocument();
  });
});
