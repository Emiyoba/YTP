import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError } from "@/lib/api-client";
import type { AuthoringOptions, Course } from "@/lib/courses";
import { moved, orderOf } from "@/lib/courses";

const put = vi.fn();
const post = vi.fn();
const del = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a), post: (...a: unknown[]) => post(...a), delete: (...a: unknown[]) => del(...a), get: vi.fn() },
}));
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const { CourseEditor } = await import("./course-editor");
const { PlainText } = await import("./course-preview");
const { ReviewWorkspace } = await import("./review-workspace");

const options: AuthoringOptions = {
  categories: [{ id: "c1", name: "Finance basics" }],
  video_hosts: [{ id: "h1", name: "YouTube" }],
  languages: [
    { code: "en", name: "English" },
    { code: "other", name: "Other" },
  ],
  levels: ["beginner", "intermediate", "advanced"],
  issues: ["record", "none"],
  access: ["open"],
  limits: { modules: 20, lessons: 20, items: 30, files: 100, questions: 50, options: 8 },
};

function course(over: Partial<Course> = {}): Course {
  return {
    id: "k1",
    slug: "bookkeeping-abc123",
    status: "active",
    access: "write",
    title: "Bookkeeping basics",
    version_status: "draft",
    provider: { id: "p1", kind: "trainer", public_name: "Mwila Phiri Training", organisation_id: null, status: "approved" },
    modules: [
      {
        id: "m1",
        position: 1,
        title: "Getting started",
        summary: null,
        lessons: [
          {
            id: "l1",
            position: 1,
            title: "Why keep books",
            summary: null,
            items: [
              { id: "i1", position: 1, kind: "text", title: "Welcome", required: true, body: "Hello", file: null, url: null, source_url: null, video_host: null, summary: null },
              { id: "i2", position: 2, kind: "video", title: "Tour", required: false, body: null, file: null, url: "https://www.youtube-nocookie.com/embed/x", source_url: null, video_host: { id: "h1", name: "YouTube" }, summary: "A tour of a cash book." },
            ],
          },
        ],
      },
    ],
    updated_at: "2026-12-15T10:00:00Z",
    published_version_no: null,
    read_only_reason: null,
    editable: true,
    readiness: [],
    can: { submit: true, withdraw: false, start_version: false, unpublish: false, republish: false, delete: true },
    published: null,
    version: {
      id: "v1",
      version_no: 1,
      status: "draft",
      revision: 3,
      submitted_at: null,
      decided_at: null,
      published_at: null,
      title: "Bookkeeping basics",
      summary: null,
      objectives: [],
      category_id: null,
      category: null,
      level: null,
      language: "en",
      language_other: null,
      estimated_hours: null,
      prerequisites: null,
      issues: "none",
      access: "open",
      image: null,
      rights: { confirmed: false, confirmed_at: null, third_party_material: null },
    },
    instructors: [],
    is_organisation: false,
    ...over,
  } as Course;
}

beforeEach(() => {
  put.mockReset();
  post.mockReset();
  del.mockReset();
});

describe("course editor (M8.3)", () => {
  it("saves the page with the revision and shows a conflict as the server words it (C7)", async () => {
    put.mockRejectedValueOnce(new ApiError(409, "Someone else changed this course. Reload to see their changes."));
    render(<CourseEditor initial={course()} options={options} tab="page" base="/app/partner/courses" />);
    const form = screen.getByRole("form", { name: "Course page details" });
    fireEvent.change(within(form).getByLabelText("Course title"), { target: { value: "Bookkeeping for traders" } });
    fireEvent.click(within(form).getByRole("button", { name: "Save course page" }));
    expect(await screen.findByText("Someone else changed this course. Reload to see their changes.")).toBeInTheDocument();
    expect(put).toHaveBeenCalledWith("/learning/authoring/courses/k1/draft", expect.objectContaining({ revision: 3, title: "Bookkeeping for traders", access: "open" }));
  });

  it("offers a certificate only once quizzes exist (C11) and asks the language name for Other (C12)", () => {
    render(<CourseEditor initial={course()} options={options} tab="page" base="/app/partner/courses" />);
    expect(screen.getByRole("radio", { name: /Certificate of completion/ })).toBeDisabled();
    expect(screen.getByRole("radio", { name: "Record of completion" })).toBeEnabled();
    expect(screen.queryByLabelText("Name of the language")).toBeNull();
    fireEvent.change(screen.getByLabelText("Language"), { target: { value: "other" } });
    expect(screen.getByLabelText("Name of the language")).toBeInTheDocument();
  });

  it("shows the instructors tab only for organisations and reads only when the reason says so", () => {
    const { unmount } = render(<CourseEditor initial={course()} options={options} tab="page" base="/x" />);
    expect(screen.queryByRole("link", { name: "Instructors" })).toBeNull();
    unmount();
    render(<CourseEditor initial={course({ access: "read", editable: false, read_only_reason: "You can read this course because you are one of its instructors.", is_organisation: true })} options={options} tab="structure" base="/x" />);
    expect(screen.getByRole("link", { name: "Instructors" })).toBeInTheDocument();
    expect(screen.getByText("You can read this course because you are one of its instructors.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /^Remove / })).toBeNull();
    expect(screen.queryByRole("button", { name: "Add a module" })).toBeNull();
  });

  it("moves an item down by sending the whole order", async () => {
    put.mockResolvedValue({ data: course() });
    render(<CourseEditor initial={course()} options={options} tab="structure" base="/x" />);
    expect(screen.getByRole("button", { name: "Move item Welcome up" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Move item Welcome down" }));
    await screen.findByText("Order saved.");
    expect(put).toHaveBeenCalledWith("/learning/authoring/courses/k1/order", { modules: [{ id: "m1", lessons: [{ id: "l1", items: ["i2", "i1"] }] }] });
  });

  it("shows a video with its summary and opens it on the host's site (Z5)", () => {
    render(<CourseEditor initial={course()} options={options} tab="preview" base="/x" />);
    expect(screen.getByText("Preview: learners can't see this yet. Courses are published after YTP reviews them.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Watch on YouTube (opens another website)" })).toHaveAttribute("target", "_blank");
  });
});

describe("review (M8.4)", () => {
  it("lists what is missing and keeps Send for review off until ready (V2)", () => {
    render(<CourseEditor initial={course({ readiness: [{ key: "rights", message: "Confirm the rights declaration for this version." }] })} options={options} tab="review" base="/x" />);
    expect(screen.getByRole("list", { name: "Still to do" })).toHaveTextContent("Confirm the rights declaration for this version.");
    expect(screen.getByRole("button", { name: "Send for review" })).toBeDisabled();
  });

  it("sends with the revision and shows the new status", async () => {
    const sent = course({ editable: false, version: { ...course().version, status: "submitted", submitted_at: "2026-12-15T10:00:00Z" }, can: { ...course().can, submit: false, withdraw: true } });
    post.mockResolvedValueOnce({ data: sent });
    const { api } = await import("@/lib/api-client");
    vi.mocked(api.get).mockResolvedValueOnce({ data: [] });
    render(<CourseEditor initial={course()} options={options} tab="review" base="/x" />);
    fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
    expect(await screen.findByText("Sent for review.")).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith("/learning/authoring/courses/k1/submit", { revision: 3 });
    expect(screen.getByRole("button", { name: "Take it back from review" })).toBeInTheDocument();
    expect(screen.getAllByText("Waiting for YTP review", { exact: false }).length).toBeGreaterThan(0);
  });

  it("shows the reviewer's message signed YTP reviewer, and a published course offers Make changes", () => {
    const history = [{ id: "e1", version_no: 1, event: "changes_requested", from: "in_review", to: "changes_requested", at: "2026-12-15T10:00:00Z", reason: null, by: "YTP reviewer", message: "Add a lesson on receipts." }];
    const { unmount } = render(<CourseEditor initial={course({ version: { ...course().version, status: "changes_requested" } })} options={options} tab="review" base="/x" history={history} />);
    expect(screen.getByText("Message from the YTP reviewer")).toBeInTheDocument();
    expect(screen.getByRole("list", { name: "Course history" })).toHaveTextContent("YTP reviewer");
    unmount();
    render(
      <CourseEditor
        initial={course({ editable: false, version: { ...course().version, status: "published" }, published: { version_no: 1, status: "published", published_at: "2026-12-15T10:00:00Z" }, can: { ...course().can, submit: false, start_version: true, unpublish: true, delete: false } })}
        options={options}
        tab="structure"
        base="/x"
      />,
    );
    expect(screen.getByText(/This version is published and can't change/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Add a module" })).toBeNull();
  });

  it("a reviewer approves only with the whole checklist, and messages are required for changes (V8, V9)", async () => {
    const detail = {
      id: "v1", course_id: "k1", slug: "s", provider: { ...course().provider, about: null }, version: { ...course().version, status: "in_review" }, modules: course().modules,
      rights_confirmed_by: "Mwila Phiri", reviewer: "Ruth Banda", mine: true, conflict: null, paused: false, changes: null, history: [],
      checklist: [{ key: "accurate", label: "The course is accurate." }, { key: "safe", label: "Nothing harmful." }],
    };
    post.mockRejectedValueOnce(new ApiError(422, "Confirm every point of the checklist before approving.", { checklist: ["Confirm every point of the checklist before approving."] }));
    render(<ReviewWorkspace initial={detail as never} />);
    const form = screen.getByRole("form", { name: "Review decision" });
    fireEvent.click(within(form).getByRole("checkbox", { name: "The course is accurate." }));
    fireEvent.click(within(form).getByRole("button", { name: "Approve and publish" }));
    expect(await within(form).findAllByText("Confirm every point of the checklist before approving.")).not.toHaveLength(0);
    expect(post).toHaveBeenCalledWith("/admin/learning/reviews/v1/approve", { checklist: { accurate: true, safe: false }, message: null });
    fireEvent.click(within(form).getByRole("radio", { name: "Ask for changes" }));
    expect(within(form).getByLabelText("What the provider should know (required)")).toBeInTheDocument();
    expect(within(form).queryByRole("checkbox")).toBeNull();

    // The form goes away with the decision; the page keeps the confirmation.
    post.mockResolvedValueOnce({ data: { ...detail, version: { ...detail.version, status: "changes_requested" }, mine: false, reviewer: null } });
    fireEvent.change(within(form).getByLabelText("What the provider should know (required)"), { target: { value: "Please add a lesson on receipts." } });
    fireEvent.click(within(form).getByRole("button", { name: "Ask for changes" }));
    expect(await screen.findByText("Changes asked for. The provider has been told.")).toBeInTheDocument();
    expect(screen.queryByRole("form", { name: "Review decision" })).toBeNull();
  });
});

describe("helpers", () => {
  it("renders plain text with bullets and links, never HTML (C3)", () => {
    render(<PlainText text={"Read <b>this</b>.\n\n- One\n- Two https://www.zra.org.zm/x"} />);
    expect(screen.getByText("Read <b>this</b>.")).toBeInTheDocument();
    expect(screen.getAllByRole("listitem")).toHaveLength(2);
    expect(screen.getByRole("link", { name: "https://www.zra.org.zm/x" })).toHaveAttribute("rel", "noopener noreferrer nofollow");
  });

  it("moves and orders", () => {
    expect(moved([1, 2, 3], 0, -1)).toEqual([1, 2, 3]);
    expect(moved([1, 2, 3], 1, 1)).toEqual([1, 3, 2]);
    expect(orderOf(course().modules)).toEqual({ modules: [{ id: "m1", lessons: [{ id: "l1", items: ["i1", "i2"] }] }] });
  });
});
