import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { noticeWorkspace } from "@/components/app/notification-bell";
import type { LearningModerationNotice, LearningNoticePreferences, LearningReportDetail, LearningStaffLists } from "@/lib/learning-safety";
import { countLabel } from "@/lib/learning-safety";

const put = vi.fn();
const post = vi.fn();
const get = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a), post: (...a: unknown[]) => post(...a), get: (...a: unknown[]) => get(...a) },
}));

const { LearningAppeals, LearningModerationNotices, LearningNoticePreferencesForm, LearningReportPanel, LearningReportView } = await import("./learning-safety");

beforeEach(() => {
  put.mockReset();
  post.mockReset();
  get.mockReset();
});

const prefs: LearningNoticePreferences = {
  groups: [
    { group: "courses", label: "Courses: enrolled, new versions, access ending, paused or closing", email: true },
    { group: "progress", label: "Progress: completions, certificates and quiz results", email: true },
  ],
  always_emailed: "Cohort invitations, YTP moderation decisions, and changes to your certificates are always emailed.",
};

describe("M8.10: learning notices", () => {
  it("shows the learning list on Learning Centre and Partner pages", () => {
    const talent = [{ slug: "talent" as const, name: "Talent" }];
    expect(noticeWorkspace("/app/learning/my/1", talent)).toBe("learning");
    expect(noticeWorkspace("/app/partner/courses", [{ slug: "partner" as const, name: "Partner" }])).toBe("learning");
    expect(noticeWorkspace("/app/talent", talent)).toBe("talent");
  });

  it("saves email choices per group", async () => {
    put.mockResolvedValue({ data: { ...prefs, groups: [prefs.groups[0], { ...prefs.groups[1], email: false }] } });
    render(<LearningNoticePreferencesForm initial={prefs} />);
    expect(screen.getByText(prefs.always_emailed)).toBeVisible();
    const save = screen.getByRole("button", { name: "Save email choices" });
    expect(save).toBeDisabled();
    fireEvent.click(screen.getByRole("checkbox", { name: prefs.groups[1].label }));
    fireEvent.click(save);
    expect(await screen.findByText("Your email choices are saved.")).toBeVisible();
    expect(put).toHaveBeenCalledWith("/learning/notice-preferences", { email: { courses: true, progress: false } });
  });
});

describe("M8.10: reporting", () => {
  it("reports an item, asking copyright reporters which work is theirs", async () => {
    post.mockResolvedValue({ data: { id: "r1", status: "open" } });
    render(<LearningReportPanel courseId="c1" providerId="p1" providerName="Mwila Phiri Training" items={[{ id: "i1", title: "ZRA guide" }]} />);
    fireEvent.click(screen.getByRole("button", { name: "Report something in this course" }));
    const form = screen.getByRole("form", { name: "Send a report to YTP" });
    fireEvent.change(within(form).getByLabelText("What is it about"), { target: { value: "i1" } });
    fireEvent.change(within(form).getByLabelText("Reason"), { target: { value: "copyright" } });
    expect(within(form).getByText("Tell us which work is yours or who owns it, and where it appears in the course.")).toBeVisible();
    const details = within(form).getByLabelText("What is wrong");
    expect(details).toBeRequired();
    fireEvent.change(details, { target: { value: "My own published guide." } });
    fireEvent.click(within(form).getByRole("button", { name: "Send report" }));
    expect(await screen.findByText("Thank you. YTP will look at your report. The provider is not told who reported.")).toBeVisible();
    expect(post).toHaveBeenCalledWith("/learning/reports", { target_type: "item", target_id: "i1", reason: "copyright", details: "My own published guide." });
  });

  it("offers the course and the provider by name", () => {
    render(<LearningReportPanel courseId="c1" providerId="p1" providerName="Mwila Phiri Training" items={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "Report something in this course" }));
    const select = screen.getByLabelText("What is it about");
    expect(within(select).getAllByRole("option").map((o) => o.textContent)).toEqual(["The course as a whole", "The provider, Mwila Phiri Training"]);
    expect(screen.getByLabelText("What is wrong (optional)")).not.toBeRequired();
  });
});

const notice: LearningModerationNotice = {
  id: "a1",
  action: "hide_item",
  what: 'the item "ZRA guide"',
  reason: "Material copied without permission.",
  provider: "Mwila Phiri Training",
  created_at: "2026-12-18T08:00:00Z",
  reversed: false,
  appeal: null,
  can_appeal: true,
};

describe("M8.10: moderation notices and appeals", () => {
  it("lets the provider ask once for a review", async () => {
    post.mockResolvedValue({ data: { id: "p1", status: "pending" } });
    get.mockResolvedValue({ data: [{ ...notice, can_appeal: false, appeal: { status: "pending", message: "Linked, not copied.", decision_reason: null, decided_at: null } }] });
    render(<LearningModerationNotices initial={[notice]} />);
    expect(screen.getByText("Reason: Material copied without permission.")).toBeVisible();
    fireEvent.click(screen.getByRole("button", { name: "Ask for a review" }));
    fireEvent.change(screen.getByLabelText("Why should it be reviewed?"), { target: { value: "Linked, not copied." } });
    fireEvent.click(screen.getByRole("button", { name: "Send request for review" }));
    expect(await screen.findByText(/A different moderator will decide/)).toBeVisible();
    expect(post).toHaveBeenCalledWith("/learning/moderation/a1/appeal", { message: "Linked, not copied." });
    expect(screen.getByText(/waiting for a decision/)).toBeVisible();
    expect(screen.queryByRole("button", { name: "Ask for a review" })).toBeNull();
  });

  it("says when there is nothing", () => {
    render(<LearningModerationNotices initial={[]} />);
    expect(screen.getByText("YTP has made no moderation decisions about your courses or provider record.")).toBeVisible();
  });

  it("only lets a different moderator decide", () => {
    const action = { id: "a1", action: "hide_item" as const, label: "Hide the item", what: 'the item "ZRA guide"', reason: "Copied.", target_type: "item" as const, target_id: "i1", moderator: "Ada Banda", created_at: "2026-12-18T08:00:00Z" };
    const lists: LearningStaffLists = {
      appeals: [
        { id: "p1", message: "Linked, not copied.", submitted_by: "Mwila Phiri", created_at: "2026-12-18T09:00:00Z", action, can_decide: false },
        { id: "p2", message: "Please look again.", submitted_by: "Mwila Phiri", created_at: "2026-12-18T09:00:00Z", action: { ...action, id: "a2" }, can_decide: true },
      ],
      actions: [action],
    };
    render(<LearningAppeals initial={lists} />);
    expect(screen.getByText(/Another moderator must decide this/)).toBeVisible();
    expect(screen.getAllByRole("form")).toHaveLength(1);
  });
});

const report: LearningReportDetail = {
  id: "r1",
  target_type: "item",
  target_id: "i1",
  reason: "copyright",
  reason_label: "Someone else's work used without permission",
  status: "open",
  course: { id: "c1", title: "Bookkeeping basics", slug: "bookkeeping-basics", status: "active" },
  provider_name: "Mwila Phiri Training",
  own: false,
  created_at: "2026-12-18T08:00:00Z",
  details: "Copied from my guide.",
  handled_by: null,
  handled_at: null,
  target: { kind: "item", id: "i1", item_kind: "link", title: "ZRA guide", body: null, url: "https://www.zra.org.zm/x", summary: "Read it.", document_id: null, file_mode: null, version_no: 1, version_status: "published", hidden: false },
  provider: { id: "p1", public_name: "Mwila Phiri Training", status: "approved", kind: "trainer" },
  other_open_reports: 0,
  history: [],
  actions: ["hide_item", "unpublish_course", "suspend_course", "warn_provider", "suspend_provider"],
};

describe("M8.10: a learning report for staff", () => {
  it("acts on the right target with a reason", async () => {
    post.mockResolvedValue({ data: { id: "x", action: "hide_item" } });
    get.mockResolvedValue({ data: { ...report, status: "actioned", actions: ["restore_item"] } });
    render(<LearningReportView initial={report} />);
    fireEvent.change(screen.getByLabelText("Action"), { target: { value: "suspend_course" } });
    expect(screen.getByText(/its learners pause and are told/)).toBeVisible();
    fireEvent.change(screen.getByLabelText("Reason the provider will see"), { target: { value: "Checking a concern." } });
    fireEvent.click(screen.getByRole("button", { name: "Confirm action" }));
    expect(await screen.findByText(/Suspend the course: done/)).toBeVisible();
    expect(post).toHaveBeenCalledWith("/admin/learning/moderation/actions", { action: "suspend_course", target_id: "c1", reason: "Checking a concern.", report_id: "r1" });
  });

  it("refuses its own organisation's reports", () => {
    render(<LearningReportView initial={{ ...report, own: true }} />);
    expect(screen.getByText(/another moderator must handle it/)).toBeVisible();
    expect(screen.queryByRole("button", { name: "Confirm action" })).toBeNull();
  });

  it("words suppressed totals", () => {
    expect(countLabel("fewer than 5")).toBe("fewer than 5");
    expect(countLabel("hidden")).toBe("Not shown");
    expect(countLabel(7)).toBe("7");
  });
});
