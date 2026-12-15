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
  limits: { modules: 20, lessons: 20, items: 30, files: 100 },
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
    read_only_reason: null,
    version: {
      id: "v1",
      version_no: 1,
      status: "draft",
      revision: 3,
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
    render(<CourseEditor initial={course({ access: "read", read_only_reason: "You can read this course because you are one of its instructors.", is_organisation: true })} options={options} tab="structure" base="/x" />);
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
