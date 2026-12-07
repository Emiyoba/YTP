import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { Posting } from "@/lib/auth/types";

import { navigation } from "../../../vitest.setup";

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() };
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: {
    get: (...a: unknown[]) => api.get(...a),
    post: (...a: unknown[]) => api.post(...a),
    put: (...a: unknown[]) => api.put(...a),
    patch: (...a: unknown[]) => api.patch(...a),
    delete: (...a: unknown[]) => api.delete(...a),
  },
}));

const { ApiError } = await import("@/lib/api-client");
const { PostingForm } = await import("./posting-form");
const { PostingActions } = await import("./posting-actions");

const provinces = [{ id: "p1", slug: "copperbelt", name: "Copperbelt" }];
const posting = (over: Partial<Posting> = {}): Posting => ({
  id: "j1",
  reopened_at: null,
  reopen_refusal: null,
  type: "job",
  title: "Solar technician",
  status: "draft",
  closing_date: "2027-01-15",
  published_at: null,
  created_by: "Enock Miyoba",
  can_manage: true,
  updated_at: "2026-12-03T08:00:00Z",
  description: null,
  responsibilities: null,
  requirements: null,
  education_level: null,
  experience_level: null,
  province: null,
  town: null,
  work_arrangement: null,
  employment_type: null,
  openings: null,
  opens_on: null,
  questions: [],
  pay_min: null,
  pay_max: null,
  pay_period: null,
  duration_weeks: null,
  is_paid: null,
  supervisor_role: null,
  learning_objectives: null,
  counts_as_attachment: null,
  skills: [],
  missing: [{ field: "description", label: "Description" }],
  closed_at: null,
  closed_reason: null,
  revisions: [],
  ...over,
});

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
});

describe("PostingForm (M3.3)", () => {
  it("creates a draft with the fields given and opens it", async () => {
    api.post.mockResolvedValue({ data: posting({ id: "new1" }) });
    render(<PostingForm organisationId="o1" provinces={provinces} />);
    const form = screen.getByRole("form", { name: "Create a posting" });
    fireEvent.change(within(form).getByLabelText("Title"), { target: { value: "Solar technician" } });
    fireEvent.change(within(form).getByLabelText("Province"), { target: { value: "p1" } });
    fireEvent.click(within(form).getByRole("button", { name: "Add a question" }));
    fireEvent.change(within(form).getByLabelText("Question 1"), { target: { value: "Do you drive?" } });
    fireEvent.submit(form);
    await waitFor(() => expect(api.post).toHaveBeenCalled());
    const [path, body] = api.post.mock.calls[0] as [string, Record<string, unknown>];
    expect(path).toBe("/employer/organisations/o1/postings");
    expect(body).toMatchObject({ type: "job", title: "Solar technician", province_id: "p1", questions: ["Do you drive?"], description: null, is_paid: null });
    expect(navigation.router.push).toHaveBeenCalledWith("/app/employer/organisations/o1/postings/new1");
  });

  it("shows internship fields only for internships and the API's field errors", async () => {
    api.patch.mockRejectedValue(new ApiError(422, "Invalid", { pay_min: ["An unpaid internship has no pay amount."] }));
    render(<PostingForm organisationId="o1" posting={posting()} provinces={provinces} />);
    expect(screen.queryByLabelText("Duration in weeks")).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Type"), { target: { value: "internship" } });
    expect(screen.getByLabelText("Duration in weeks")).toBeInTheDocument();
    expect(screen.getByText("Stipend")).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Paid or unpaid"), { target: { value: "no" } });
    expect(screen.getByLabelText("Amount in ZMW")).toBeDisabled();
    fireEvent.submit(screen.getByRole("form", { name: "Posting details" }));
    expect(await screen.findByText("An unpaid internship has no pay amount.")).toBeInTheDocument();
    expect(api.patch).toHaveBeenCalledWith("/employer/organisations/o1/postings/j1", expect.objectContaining({ type: "internship", is_paid: false }));
  });

  it("fixes the type once published", () => {
    render(<PostingForm organisationId="o1" posting={posting({ status: "published", missing: [] })} provinces={provinces} />);
    expect(screen.getByLabelText("Type")).toBeDisabled();
    expect(screen.getByRole("button", { name: "Save changes" })).toBeInTheDocument();
  });
});

describe("PostingActions (M3.3)", () => {
  it("publishes only after the no-fees confirmation", async () => {
    api.post.mockResolvedValue({});
    render(<PostingActions organisationId="o1" posting={posting({ missing: [] })} canPublish />);
    const publish = screen.getByRole("button", { name: "Publish" });
    expect(publish).toBeDisabled();
    fireEvent.click(screen.getByLabelText(/applicants are never asked to pay/));
    fireEvent.click(publish);
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/postings/j1/publish", { confirm_no_fees: true }));
    expect(await screen.findByText("Published.")).toBeInTheDocument();
  });

  it("explains that only verified organisations publish, and what is missing", () => {
    render(<PostingActions organisationId="o1" posting={posting()} canPublish={false} />);
    expect(screen.getByText(/Only a verified organisation can publish/)).toBeInTheDocument();
    expect(screen.getByText("Still needed before publishing: Description.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Publish" })).not.toBeInTheDocument();
  });

  it("closes a published posting and lists changes to its terms", async () => {
    api.post.mockResolvedValue({});
    render(
      <PostingActions
        organisationId="o1"
        canPublish
        posting={posting({ status: "published", missing: [], revisions: [{ at: "2026-12-04T08:00:00Z", fields: ["pay_min", "pay_max", "closes_at"] }] })}
      />,
    );
    expect(screen.getByText(/pay, closing date/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Close now" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/postings/j1/close"));
  });

  it("recruiters who did not create the posting cannot act on it", () => {
    render(<PostingActions organisationId="o1" posting={posting({ can_manage: false, missing: [] })} canPublish />);
    expect(screen.queryByRole("button", { name: "Publish" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Delete draft" })).not.toBeInTheDocument();
    expect(screen.getByText(/Only an owner or the person who created this posting/)).toBeInTheDocument();
  });
});
