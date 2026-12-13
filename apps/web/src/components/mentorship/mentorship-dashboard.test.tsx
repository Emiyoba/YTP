import { render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import type { MentorshipDashboardData } from "@/lib/mentorship";

import { MentorshipDashboard } from "./mentorship-dashboard";

const base: MentorshipDashboardData = {
  as: "mentee",
  relationships: [
    {
      id: "m-1",
      other: "Jane Phiri",
      status: "active",
      programme: null,
      sessions_held: 2,
      sessions_missed: 1,
      milestones: { achieved: 1, total: 3, waiting: 1, overdue: 1 },
      goals: [{ id: "g-1", title: "Write a strong CV", achieved: 1, total: 3 }],
      actions: { open: 2, overdue: 1 },
      last_activity_at: "2027-02-28T10:00:00Z",
    },
  ],
  milestones_waiting: [{ id: "ms-1", mentorship_id: "m-1", other: "Jane Phiri", title: "Second draft", status: "marked_done", due_on: null, marked_done_at: "2027-02-28T10:00:00Z" }],
  milestones_overdue: [{ id: "ms-2", mentorship_id: "m-1", other: "Jane Phiri", title: "Cover letter", status: "in_progress", due_on: "2027-02-20", marked_done_at: null }],
  actions: { total: 2, items: [{ id: "a-1", mentorship_id: "m-1", other: "Jane Phiri", title: "Send CV draft", due_on: "2027-02-25", overdue: true }] },
  upcoming: [
    {
      id: "s-1",
      title: "CV review",
      kind: "one_to_one",
      status: "scheduled",
      starts_at: "2027-03-03T08:00:00Z",
      duration_minutes: 60,
      mentorship_id: "m-1",
      other: "Jane Phiri",
      agenda_items: 1,
      my_agenda_items: 0,
    },
  ],
  materials: [{ id: "sh-1", mentorship_id: "m-1", other: "Jane Phiri", title: "CV guide", kind: "link", shared_at: "2027-02-27T10:00:00Z" }],
};

describe("M7.10: the mentorship dashboard", () => {
  it("shows the mentee what waits, sessions, actions, progress and new materials", () => {
    render(<MentorshipDashboard data={base} timeZone="Africa/Lusaka" />);
    const panel = screen.getByRole("region", { name: "At a glance" });
    expect(within(panel).getByText(/It counts as achieved only when you confirm it/)).toBeVisible();
    expect(within(panel).getByRole("link", { name: "Confirm or return Second draft" })).toHaveAttribute("href", "/app/mentorship/m/m-1#goals-heading");
    expect(within(panel).getByText(/3 Mar 2027.*10:00 \(Africa\/Lusaka\)/)).toBeVisible();
    expect(within(panel).getByText(/Add your questions so your mentor can prepare/)).toBeVisible();
    expect(within(panel).getByRole("link", { name: "Open the session CV review" })).toHaveAttribute("href", "/app/mentorship/sessions/s-1");
    expect(within(panel).getByText("Overdue")).toBeVisible();
    expect(within(panel).getByText(/due 25 Feb 2027/)).toBeVisible();
    expect(within(panel).getByText(/was due 20 Feb 2027/)).toBeVisible();
    expect(within(panel).getByText(/2 sessions held, 1 missed · 1 of 3 milestones achieved · 2 open action items/)).toBeVisible();
    const bar = within(panel).getByRole("progressbar", { name: "Write a strong CV, with Jane Phiri: 1 of 3 milestones achieved" });
    expect(bar).toHaveAttribute("value", "1");
    expect(bar).toHaveAttribute("max", "3");
    expect(within(panel).getByRole("link", { name: "Open CV guide" })).toHaveAttribute("href", "/app/mentorship/m/m-1#materials-heading");
  });

  it("asks the mentor to acknowledge, counts waiting requests and hides mentee-only parts", () => {
    render(
      <MentorshipDashboard
        data={{ ...base, as: "mentor", materials: undefined, requests_waiting: 2, milestones_waiting: [{ ...base.milestones_waiting[0], status: "achieved", title: "First draft" }] }}
        timeZone="Africa/Lusaka"
      />,
    );
    expect(screen.getByText("2 requests wait for your answer")).toBeVisible();
    expect(screen.getByRole("link", { name: "Acknowledge First draft" })).toBeVisible();
    expect(screen.getByRole("heading", { name: "Your mentees" })).toBeVisible();
    expect(screen.queryByText(/Add your questions/)).toBeNull();
    expect(screen.queryByRole("heading", { name: "Newly shared with you" })).toBeNull();
  });

  it("explains an empty dashboard", () => {
    render(<MentorshipDashboard data={{ ...base, relationships: [], upcoming: [], milestones_waiting: [], milestones_overdue: [], actions: { total: 0, items: [] }, materials: [] }} timeZone="Africa/Lusaka" />);
    expect(screen.getByText(/You have no active mentorships yet/)).toBeVisible();
  });
});
