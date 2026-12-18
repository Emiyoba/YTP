import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { adminNavFor, adminTools } from "@/lib/admin-tools";
import type { SessionUser } from "@/lib/auth/types";
import { comingSoon, isCurrent, talentNav } from "@/lib/talent-nav";
import { clientNav, currentItem, employerNavFor, mentorNav, partnerNav } from "@/lib/workspace-nav";
import { navigation } from "../../../vitest.setup";
import { ComingSoonModule, ComingSoonPanel } from "./coming-soon";
import { WorkspaceSidebar } from "./workspace-sidebar";

const labels = [
  "Overview",
  "My Talent Profile",
  "My CVs",
  "Jobs & Internships",
  "Skills Marketplace",
  "Mentorship home",
  "Find a mentor",
  "Organisations and programmes",
  "My requests",
  "My mentorships",
  "Privacy and blocking",
  "Learning Centre",
  "Account Settings",
];

describe("talent navigation config", () => {
  it("has every section in order, with mentorship as its own group (U6a)", () => {
    expect(talentNav.map((i) => i.label)).toEqual(labels);
    expect(talentNav.filter((i) => i.group === "Mentorship").every((i) => i.href.startsWith("/app/talent/mentorship"))).toBe(true);
    expect(currentItem("/app/talent/mentorship/requests", talentNav)?.label).toBe("My requests");
    expect(currentItem("/app/talent/mentorship", talentNav)?.label).toBe("Mentorship home");
  });

  it("marks the open sections available (Stage 2, Stage 7, M3.4, M7.4, M8.5)", () => {
    expect(talentNav.filter((i) => i.available).map((i) => i.label)).toEqual(labels.filter((l) => l !== "Skills Marketplace"));
    expect(talentNav.find((i) => i.label === "Learning Centre")?.href).toBe("/app/learning");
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
  it("shows each group as a drop-down, with the current page's group open and the current page marked", () => {
    navigation.pathname = "/app/talent/cvs";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);

    const nav = screen.getByRole("navigation", { name: "Talent workspace" });
    const group = (name: string) => within(nav).getByRole("button", { name });
    expect(group("Profile and jobs")).toHaveAttribute("aria-expanded", "true");
    expect(group("Mentorship")).toHaveAttribute("aria-expanded", "false");
    expect(within(nav).queryByRole("button", { name: "Learning and account" })).toBeNull(); // Learning Centre and Account Settings stand alone
    const open = talentNav.filter((i) => !i.group || i.group === "Profile and jobs");
    expect(within(nav).getAllByRole("link").map((a) => a.getAttribute("href"))).toEqual(open.map((i) => i.href));
    expect(within(nav).getByRole("link", { name: /My CVs/ })).toHaveAttribute("aria-current", "page");

    // Opening the others shows every section, in order, with only the current one marked.
    fireEvent.click(group("Mentorship"));
    expect(group("Mentorship")).toHaveAttribute("aria-expanded", "true");
    const links = within(nav).getAllByRole("link");
    expect(links.map((a) => a.getAttribute("href"))).toEqual(talentNav.map((i) => i.href));
    expect(links.filter((a) => a.getAttribute("aria-current") === "page")).toHaveLength(1);

    // And closing the current page's group hides it.
    fireEvent.click(group("Profile and jobs"));
    expect(group("Profile and jobs")).toHaveAttribute("aria-expanded", "false");
    expect(within(nav).queryByRole("link", { name: /My CVs/ })).toBeNull();
    expect(document.getElementById(group("Profile and jobs").getAttribute("aria-controls") ?? "")).not.toBeVisible();
  });

  it("labels unavailable sections Coming soon", () => {
    navigation.pathname = "/app/talent";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);
    const nav = screen.getByRole("navigation", { name: "Talent workspace" });
    fireEvent.click(within(nav).getByRole("button", { name: "Profile and jobs" }));
    expect(within(nav).getAllByText("Coming soon")).toHaveLength(1); // Jobs in M3.4, Mentorship in M7.4, Learning in M8.5
    expect(within(nav).getByRole("link", { name: /Skills Marketplace/ })).toHaveTextContent("Coming soon");
    expect(within(within(nav).getByRole("link", { name: /Account Settings/ })).queryByText("Coming soon")).toBeNull();
  });

  it("offers a mobile menu button that opens the same navigation in a drawer", async () => {
    navigation.pathname = "/app/talent";
    render(<WorkspaceSidebar label="Talent workspace" items={talentNav} />);
    expect(screen.getByText("Overview", { selector: "span.text-sm" })).toBeInTheDocument(); // current section label

    fireEvent.click(screen.getByRole("button", { name: "Menu" }));
    const drawer = await screen.findByRole("dialog");
    // Overview, Learning Centre and Account Settings, with the two groups closed until opened.
    await waitFor(() => expect(within(drawer).getAllByRole("link")).toHaveLength(3));
    for (const name of ["Profile and jobs", "Mentorship"]) fireEvent.click(within(drawer).getByRole("button", { name }));
    expect(within(drawer).getAllByRole("link")).toHaveLength(talentNav.length);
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

describe("workspace navigation (U2)", () => {
  const staff = (permissions: string[]) =>
    ({
      id: "s1",
      first_name: "Ada",
      last_name: "Staff",
      full_name: "Ada Staff",
      email: "ada@example.org",
      email_verified: true,
      status: "active",
      roles: [],
      permissions,
      workspaces: [{ slug: "admin", name: "Administration" }],
      active_workspace: "admin",
    }) satisfies SessionUser;

  it("lists only the admin tools the permissions open, the same as the landing page", () => {
    const user = staff(["users.view", "talent.registry.view", "registry.audit.view"]);
    expect(adminNavFor(user).map((i) => i.label)).toEqual(["Overview", "Users", "Talent registry", "Registry access log"]);
    expect(adminTools(user).map((t) => t.href)).toEqual(adminNavFor(user).slice(1).map((i) => i.href));
    expect(adminNavFor(staff([])).map((i) => i.label)).toEqual(["Overview"]);
  });

  it("marks only the most specific match current", () => {
    const items = adminNavFor(staff(["talent.registry.view", "registry.audit.view"]));
    expect(currentItem("/app/admin/registry/access-log", items)?.label).toBe("Registry access log");
    expect(currentItem("/app/admin/registry", items)?.label).toBe("Talent registry");
    expect(currentItem("/app/admin", items)?.label).toBe("Overview");
    expect(currentItem("/app/mentor", mentorNav)?.label).toBe("Overview");
  });

  it("shows the employer wallet only while payments are on", () => {
    expect(employerNavFor(false).map((i) => i.label)).toEqual(["Overview", "Notifications"]);
    expect(employerNavFor(true).map((i) => i.label)).toEqual(["Overview", "Notifications", "Credits and payments"]);
  });

  it("lists grouped items under their headings, ungrouped ones first", () => {
    navigation.pathname = "/app/admin/finance/packages";
    render(<WorkspaceSidebar label="Administration" items={adminNavFor(staff(["payments.view_all", "users.view"]))} />);
    const nav = screen.getByRole("navigation", { name: "Administration" });
    // The current page's group is open; the others are closed drop-downs.
    expect(within(nav).getAllByRole("link").map((a) => a.textContent)).toEqual(["Overview", "Finance"]);
    expect(within(nav).getByRole("button", { name: "People" })).toHaveAttribute("aria-expanded", "false");
    expect(within(nav).getByRole("button", { name: "Finance and audit" })).toHaveAttribute("aria-expanded", "true");
    fireEvent.click(within(nav).getByRole("button", { name: "People" }));
    expect(within(nav).getAllByRole("link").map((a) => a.textContent)).toEqual(["Overview", "Users", "Finance"]);
    expect(within(nav).getByRole("link", { name: "Finance" })).toHaveAttribute("aria-current", "page");
  });

  it("gives every mentor feature its own page (U5)", () => {
    expect(mentorNav.slice(1).every((i) => /^\/app\/mentor\/[a-z]+$/.test(i.href))).toBe(true);
    expect(currentItem("/app/mentor/library", mentorNav)?.label).toBe("My library");
    expect(clientNav.map((i) => i.href)).toEqual(["/app/client", "/app/mentorship"]);
    expect(partnerNav.map((i) => i.href)).toEqual(["/app/partner", "/app/partner/courses", "/app/partner/moderation", "/app/mentorship"]);
  });
});
