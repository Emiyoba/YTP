import { fireEvent, render, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ModerationNotice } from "@/lib/mentorship";

const post = vi.fn();
const get = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), get: (...a: unknown[]) => get(...a) },
}));

const { ReportButton } = await import("./report-button");
const { ModerationNotices } = await import("./mentorship-safety");

beforeEach(() => {
  post.mockReset();
  get.mockReset();
});

describe("M7.9a: reporting and moderation notices", () => {
  it("sends a report with an optional block and fetches nothing before", async () => {
    post.mockResolvedValue({ data: { blocked: true } });
    const onBlocked = vi.fn();
    render(<ReportButton targetType="message" targetId="m-1" what="this message" blockName="Jane Phiri" onBlocked={onBlocked} />);
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: "Report this message" }));
    const form = screen.getByRole("form", { name: "Send a report about this message" });
    expect(form).toBeVisible();
    fireEvent.change(screen.getByRole("combobox", { name: "Reason" }), { target: { value: "in_person" } });
    fireEvent.change(screen.getByRole("textbox", { name: "What happened (optional)" }), { target: { value: "  Asked to meet  " } });
    fireEvent.click(screen.getByRole("checkbox", { name: "Also block Jane Phiri" }));
    fireEvent.click(screen.getByRole("button", { name: "Send report" }));

    expect(await screen.findByText(/you have blocked Jane Phiri/)).toBeVisible();
    expect(post).toHaveBeenCalledWith("/mentorship/reports", {
      target_type: "message",
      target_id: "m-1",
      reason: "in_person",
      details: "Asked to meet",
      also_block: true,
    });
    expect(onBlocked).toHaveBeenCalled();
  });

  it("offers one request for review and shows the result", async () => {
    const notice: ModerationNotice = {
      id: "a-1",
      action: "suspend_mentorship",
      what: "Your mentorship",
      reason: "Asking to meet in person",
      created_at: "2026-12-12T10:00:00Z",
      reversed: false,
      appeal: null,
      can_appeal: true,
    };
    post.mockResolvedValue({ data: {} });
    get.mockResolvedValue({ data: [{ ...notice, can_appeal: false, appeal: { status: "pending", message: "It was a video call.", decision_reason: null, decided_at: null } }] });
    render(<ModerationNotices initial={[notice]} />);
    expect(screen.getByText("Reason: Asking to meet in person")).toBeVisible();
    fireEvent.click(screen.getByRole("button", { name: "Ask for a review" }));
    fireEvent.change(screen.getByRole("textbox", { name: "Why should it be reviewed?" }), { target: { value: "It was a video call." } });
    fireEvent.click(screen.getByRole("button", { name: "Send request for review" }));

    expect(await screen.findByText(/Your request for review has been sent/)).toBeVisible();
    expect(post).toHaveBeenCalledWith("/mentorship/moderation/a-1/appeal", { message: "It was a video call." });
    expect(screen.getByText(/waiting for a decision/)).toBeVisible();
    expect(screen.queryByRole("button", { name: "Ask for a review" })).toBeNull();
  });
});
