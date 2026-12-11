import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { comingSoon, isCurrent, talentNav } from "@/lib/talent-nav";
import { navigation } from "../../../vitest.setup";
import { ComingSoonModule, ComingSoonPanel } from "./coming-soon";
import { WorkspaceSidebar } from "./workspace-sidebar";

const labels = [
  "Overview",
  "My Talent Profile",
  "My CVs",
  "Jobs & Internships",
  "Skills Marketplace",
  "Mentorship",
  "Learning Centre",
  "Account Settings",
];

describe("talent navigation config", () => {
  it("has the eight approved sections, in order", () => {
    expect(talentNav.map((i) => i.label)).toEqual(labels);
  });

  it("marks the open sections available (Stage 2, Stage 7, M3.4, M7.4)", () => {
    expect(talentNav.filter((i) => i.available).map((i) => i.label)).toEqual(["Overview", "My Talent Profile", "My CVs", "Jobs & Internships", "Mentorship", "Account Settings"]);
  });

  it("matches Overview exactly and other sections with their sub-pages", () => {
    const overview = talentNav[0];
    const profile = talentNav[1];
    expect(isCurrent("/app/talent", overview)).toBe(true);
    expect(isCurrent("/app/talent/profile", overview)).toBe(false);
    expect(isCurrent("/app/talent/profile/education", profile)).toBe(true);
    expect(isCurrent("/app/talent/profiles", profile)).toBe(false);
  });
});

describe("WorkspaceSidebar", () => {
  it("renders every section as a link, marking the current one", () => {
    navigation.pathname = "/app/talent/cvs";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);

    const nav = screen.getByRole("navigation", { name: "Talent workspace" });
    const links = within(nav).getAllByRole("link");
    expect(links.map((a) => a.getAttribute("href"))).toEqual(talentNav.map((i) => i.href));
    expect(within(nav).getByRole("link", { name: /My CVs/ })).toHaveAttribute("aria-current", "page");
    expect(links.filter((a) => a.getAttribute("aria-current") === "page")).toHaveLength(1);
  });

  it("labels unavailable sections Coming soon", () => {
    navigation.pathname = "/app/talent";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);
    const nav = screen.getByRole("navigation", { name: "Talent workspace" });
    expect(within(nav).getAllByText("Coming soon")).toHaveLength(2); // Jobs & Internships opened in M3.4, Mentorship in M7.4
    expect(within(within(nav).getByRole("link", { name: /Account Settings/ })).queryByText("Coming soon")).toBeNull();
  });

  it("offers a mobile menu button that opens the same navigation in a drawer", async () => {
    navigation.pathname = "/app/talent";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);
    expect(screen.getByText("Overview", { selector: "span.text-sm" })).toBeInTheDocument(); // current section label

    fireEvent.click(screen.getByRole("button", { name: "Menu" }));
    const drawer = await screen.findByRole("dialog");
    await waitFor(() => expect(within(drawer).getAllByRole("link")).toHaveLength(8));
    expect(within(drawer).getByRole("button", { name: "Close" })).toBeInTheDocument();
  });
});

describe("Coming soon content", () => {
  it("panels and module pages show no figures", () => {
    const { container } = render(
      <>
        <ComingSoonPanel title="Latest jobs and internships">Opportunities will be listed here.</ComingSoonPanel>
        <ComingSoonModule intro={comingSoon.jobs.intro} features={comingSoon.jobs.features} />
      </>,
    );
    expect(container.textContent).not.toMatch(/\d/);
    expect(screen.getByRole("status")).toHaveTextContent("This section is not open yet.");
  });
});
