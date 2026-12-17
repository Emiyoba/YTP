import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const push = vi.fn();
vi.mock("next/navigation", () => ({ usePathname: () => "/app/learning", useRouter: () => ({ push, refresh: vi.fn() }) }));
const goTo = vi.fn();
vi.mock("@/lib/navigation", () => ({ goTo: (u: string) => goTo(u) }));
const post = vi.fn();
const del = vi.fn();
vi.mock("@/lib/api-client", () => ({
  api: { post: (...a: unknown[]) => post(...a), delete: (...a: unknown[]) => del(...a) },
  describeError: (e: unknown) => (e instanceof Error ? e.message : "Something went wrong."),
}));

import { CourseLearners } from "@/components/learning/course-learners";
import { EnrolPanel } from "@/components/learning/enrol-panel";
import { LearningView } from "@/components/learning/learning-view";
import { MyLearning } from "@/components/learning/my-learning";
import { ENROL_NOTE, type Enrolment, type EnrolmentSummary } from "@/lib/enrolments";

const summary = (over: Partial<EnrolmentSummary> = {}): EnrolmentSummary => ({
  id: "e1",
  status: "active",
  access: "full",
  course: { slug: "bookkeeping-basics-ab12cd", title: "Bookkeeping basics", provider: "Mwila Phiri Training" },
  version_no: 1,
  newer_version_no: null,
  progress: { done: 1, required: 2, percent: 50 },
  continue_item_id: "i3",
  enrolled_at: "2026-12-16T10:00:00Z",
  completed_at: null,
  withdrawn_at: null,
  access_ends_at: null,
  last_activity_at: "2026-12-16T11:00:00Z",
  certificate: null,
  can_get: null,
  ...over,
});

const enrolment = (over: Partial<Enrolment> = {}): Enrolment => ({
  ...summary(),
  done_item_ids: ["i1"],
  default_name: "Chanda Mwale",
  version: { title: "Bookkeeping basics", summary: null, objectives: [], category: null, level: "beginner", language: "en", language_other: null, estimated_hours: 2, prerequisites: null },
  modules: [
    {
      id: "m1",
      title: "Getting started",
      summary: null,
      lessons: [
        {
          id: "l1",
          title: "Why keep books",
          summary: null,
          items: [
            { id: "i1", kind: "text", title: "Welcome", required: true, body: "Books show where money goes." },
            { id: "i2", kind: "text", title: "Extra reading", required: false, body: "More about books." },
            { id: "i3", kind: "file", title: "Cash book", required: true, file: { name: "cash-book.pdf", extension: "pdf", size_bytes: 10, mode: "download", available: true } },
          ],
        },
      ],
    },
  ],
  ...over,
});

beforeEach(() => {
  push.mockReset();
  goTo.mockReset();
  post.mockReset();
  del.mockReset();
});

describe("enrolling (M8.6 A1, A2, A7)", () => {
  it("enrols in one tap after the note about what the provider sees, then opens the next item", async () => {
    post.mockResolvedValue({ data: enrolment({ done_item_ids: [], continue_item_id: "i1" }) });
    render(<EnrolPanel slug="bookkeeping-basics-ab12cd" access="open" where="app" enrolment={null} />);
    expect(screen.getByText(ENROL_NOTE)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Enrol for free" }));
    expect(post).toHaveBeenCalledWith("/learning/courses/bookkeeping-basics-ab12cd/enrol");
    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/app/learning/my/e1#item-i1"));
  });

  it("offers Continue once enrolled, and nothing to enrol in for invitation-only courses", () => {
    const { unmount } = render(<EnrolPanel slug="s" access="open" where="app" enrolment={summary()} />);
    expect(screen.getByText("You are taking this course: 50% done.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Continue" })).toHaveAttribute("href", "/app/learning/my/e1#item-i3");
    unmount();
    render(<EnrolPanel slug="s" access="invitation" where="app" enrolment={null} />);
    expect(screen.getByText(/by invitation from its provider/)).toBeInTheDocument();
    expect(screen.queryByRole("button")).toBeNull();
  });
});

describe("the learning view (M8.6 A4 to A6, A9)", () => {
  it("marks items done and undoes them; progress comes from the server", async () => {
    post.mockResolvedValue({ data: enrolment({ done_item_ids: ["i1", "i3"], status: "completed", progress: { done: 2, required: 2, percent: 100 } }) });
    render(<LearningView initial={enrolment()} />);
    expect(screen.getByText("1 of 2 required items done (50%).")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Continue with item 3 of 3" })).toHaveAttribute("href", "#item-i3");
    const cashBook = screen.getByRole("article", { name: "File: Cash book" });
    fireEvent.click(within(cashBook).getByRole("button", { name: "Mark as done: Cash book" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/items/i3/complete");
    expect(await screen.findByText("Well done: you completed this course.")).toBeInTheDocument();
    expect(screen.getByRole("progressbar", { name: "Your progress" })).toHaveAttribute("aria-valuenow", "100");
    expect(screen.queryByRole("button", { name: /Mark as done/ })).toBeNull(); // a finished course keeps its marks
  });

  it("undoes a mark while the course is in progress", async () => {
    del.mockResolvedValue({ data: enrolment({ done_item_ids: [], progress: { done: 0, required: 2, percent: 0 } }) });
    render(<LearningView initial={enrolment()} />);
    fireEvent.click(screen.getByRole("button", { name: "Undo: Welcome" }));
    expect(del).toHaveBeenCalledWith("/learning/enrolments/e1/items/i1/complete");
    expect(await screen.findByText("No longer marked as done: Welcome.")).toBeInTheDocument();
  });

  it("opening a file asks for a short link and never marks it done", async () => {
    const open = vi.spyOn(window, "open").mockReturnValue(null);
    post.mockResolvedValue({ data: { url: "https://api.example/file" } });
    render(<LearningView initial={enrolment()} />);
    fireEvent.click(screen.getByRole("button", { name: "Download the file: Cash book" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/items/i3/file-link");
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/file", "_blank", "noopener"));
    expect(screen.getByText("1 of 2 required items done (50%).")).toBeInTheDocument();
    open.mockRestore();
  });

  it("a paused course shows its outline and the record, not the content or the buttons", () => {
    const paused = enrolment({ access: "paused" });
    paused.modules[0].lessons[0].items = paused.modules[0].lessons[0].items.map(({ id, kind, title, required }) => ({ id, kind, title, required }));
    render(<LearningView initial={paused} />);
    expect(screen.getByText("This course is paused while YTP checks it. Your progress is kept.")).toBeInTheDocument();
    expect(screen.getByRole("article", { name: "Text: Welcome" })).toBeInTheDocument();
    expect(screen.queryByText("Books show where money goes.")).toBeNull();
    expect(screen.queryByRole("button", { name: /Mark as done|Undo|Download/ })).toBeNull();
  });

  it("asks before leaving", async () => {
    post.mockResolvedValue({ data: enrolment({ status: "withdrawn", access: "left" }) });
    render(<LearningView initial={enrolment()} />);
    fireEvent.click(screen.getByRole("button", { name: "Leave the course" }));
    fireEvent.click(screen.getByRole("button", { name: "Yes, leave the course" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/withdraw");
    expect(await screen.findByRole("link", { name: "Go to the course page to enrol again" })).toHaveAttribute("href", "/app/learning/bookkeeping-basics-ab12cd");
  });
});

describe("My learning and the Learners tab (M8.6 A11, A13)", () => {
  it("groups courses and invites a first course when there are none", () => {
    const { unmount } = render(<MyLearning enrolments={[]} />);
    expect(screen.getByText("You haven't started a course yet.")).toBeInTheDocument();
    unmount();
    render(<MyLearning enrolments={[summary(), summary({ id: "e2", status: "withdrawn", access: "left", course: { slug: "x", title: "Saving money", provider: "P" } })]} />);
    const progress = screen.getByRole("region", { name: "In progress" });
    expect(within(progress).getByRole("link", { name: "Continue: Bookkeeping basics" })).toHaveAttribute("href", "/app/learning/my/e1#item-i3");
    expect(within(progress).getByText("1 of 2 required items done (50%)")).toBeInTheDocument();
    const left = screen.getByRole("region", { name: "Left or ended" });
    expect(within(left).getByRole("link", { name: "Enrol again: Saving money" })).toHaveAttribute("href", "/app/learning/x");
  });

  it("shows providers first names and progress only", () => {
    render(<CourseLearners learners={[{ id: "e1", first_name: "Chanda", version_no: 1, status: "active", percent: 50, last_activity_at: null, completed_at: null }]} />);
    const row = screen.getByRole("row", { name: /Chanda/ });
    expect(row).toHaveTextContent("In progress");
    expect(row).toHaveTextContent("50%");
  });
});
