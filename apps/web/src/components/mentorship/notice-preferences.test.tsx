import { fireEvent, render, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { NoticePreferences } from "@/lib/mentorship";

const put = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a) },
}));

const { MentorshipNoticePreferences } = await import("./notice-preferences");

const initial: NoticePreferences = {
  groups: [
    { group: "requests", label: "Requests and offers", email: true },
    { group: "work", label: "Agreements, goals and milestones", email: true },
  ],
  always_emailed: "Session reminders are always emailed.",
};

beforeEach(() => put.mockReset());

describe("M7.8a: Emails about mentorship", () => {
  it("saves email choices per group and keeps the always-emailed note", async () => {
    put.mockResolvedValue({ data: { ...initial, groups: [initial.groups[0], { ...initial.groups[1], email: false }] } });
    render(<MentorshipNoticePreferences initial={initial} />);
    expect(screen.getByText("Session reminders are always emailed.")).toBeVisible();
    const save = screen.getByRole("button", { name: "Save email choices" });
    expect(save).toBeDisabled();

    fireEvent.click(screen.getByRole("checkbox", { name: "Agreements, goals and milestones" }));
    expect(save).toBeEnabled();
    fireEvent.click(save);

    expect(await screen.findByText("Your email choices are saved.")).toBeVisible();
    expect(put).toHaveBeenCalledWith("/mentorship/notice-preferences", { email: { requests: true, work: false } });
    expect(screen.getByRole("checkbox", { name: "Agreements, goals and milestones" })).not.toBeChecked();
    expect(save).toBeDisabled();
  });
});
