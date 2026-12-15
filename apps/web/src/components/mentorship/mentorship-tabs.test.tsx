import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { TabLinks } from "@/components/ui/tab-links";
import { WORK_TABS, workTab, workTabForHash, workTabHref } from "@/lib/mentorship-tabs";

const ID = "01a277d0-30f8-7326-bedd-d50a156791a2";

describe("mentorship tabs (U6b)", () => {
  it("reads the tab from the address; anything unknown is the Overview", () => {
    expect(workTab("messages")).toBe("messages");
    expect(workTab(["notes", "timeline"])).toBe("notes");
    expect(workTab(undefined)).toBe("overview");
    expect(workTab("everything")).toBe("overview");
  });

  it("gives the Overview a plain address and every other tab a ?tab=", () => {
    expect(workTabHref(ID, "overview")).toBe(`/app/mentorship/m/${ID}`);
    expect(workTabHref(ID, "materials")).toBe(`/app/mentorship/m/${ID}?tab=materials`);
  });

  it("sends old section links to their tab", () => {
    expect(workTabForHash("#messages")).toBe("messages");
    expect(workTabForHash("#sessions-heading")).toBe("sessions");
    expect(workTabForHash("#materials-heading")).toBe("materials");
    expect(workTabForHash("#modules")).toBe("materials");
    expect(workTabForHash("#actions-heading")).toBe("actions");
    expect(workTabForHash("#reflections")).toBe("notes");
    expect(workTabForHash("#private-notes")).toBe("notes");
    expect(workTabForHash("#timeline")).toBe("timeline");
    expect(workTabForHash("#goals-heading")).toBe("overview");
    expect(workTabForHash("")).toBeNull();
    expect(workTabForHash("#top")).toBeNull();
  });

  it("shows every tab as a link, with the current one marked", () => {
    render(
      <TabLinks
        label="Parts of this mentorship"
        tabs={WORK_TABS.map((t) => ({ href: workTabHref(ID, t.id), label: t.label, current: t.id === "actions" }))}
      />,
    );
    const nav = screen.getByRole("navigation", { name: "Parts of this mentorship" });
    expect(nav.querySelectorAll("a")).toHaveLength(WORK_TABS.length);
    expect(screen.getByRole("link", { name: "Action items" })).toHaveAttribute("aria-current", "page");
    expect(screen.getByRole("link", { name: "Overview" })).not.toHaveAttribute("aria-current");
    expect(screen.getByRole("link", { name: "Messages" })).toHaveAttribute("href", `/app/mentorship/m/${ID}?tab=messages`);
  });
});
