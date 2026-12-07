import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ApplicantReview, ApplicationPreview, ApplyOptions, MyApplication } from "@/lib/auth/types";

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
const { ApplyForm } = await import("./apply-form");
const { MyApplicationActions } = await import("./my-application-actions");
const { ApplicantReviewPanel } = await import("../employer/applicant-review");

const snapshot = {
  name: "Mwila Banda",
  email: "mwila@example.org",
  self_declared: true,
  profile: { category: "graduate", headline: "Electrician", bio: null, province: "Copperbelt", town: "Kitwe", availability: null },
  sections: { experience: [{ id: "e1", title: "Electrician", organisation: "ZESCO", start: "Jan 2023", current: true }] },
  taken_at: "2026-12-03T08:00:00Z",
};

const options = (over: Partial<ApplyOptions> = {}): ApplyOptions => ({
  posting: {
    id: "p1",
    type: "job",
    title: "Solar technician",
    status: "open",
    organisation: { id: "o1", name: "Copperbelt Solar Ltd", logo_url: null, verified_at: null, location: null },
    province: null,
    town: null,
    work_arrangement: null,
    employment_type: null,
    experience_level: null,
    is_paid: null,
    pay: null,
    duration_weeks: null,
    openings: 1,
    closes_at: "2027-01-15T21:59:59Z",
    closing_date: "2027-01-15",
    published_at: "2026-12-03T08:00:00Z",
    questions: ["Do you drive?"],
  },
  already_applied: null,
  cv_versions: [
    { id: "v1", title: "Technician CV", version_number: 2, source: "builder", ready: true, saved_at: "2026-12-02T08:00:00Z" },
    { id: "v2", title: "Uploaded CV", version_number: 1, source: "upload", ready: false, saved_at: "2026-12-02T08:00:00Z" },
  ],
  documents: [{ id: "d1", name: "certificate.pdf", size_bytes: 100 }],
  limits: { documents: 5, cover_note: 3000, answer: 1000 },
  ...over,
});

beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

describe("ApplyForm (M3.5)", () => {
  it("reviews exactly what will be sent, then sends it", async () => {
    const preview: ApplicationPreview = {
      organisation: "Copperbelt Solar Ltd",
      posting: "Solar technician",
      cv: { title: "Technician CV", version_number: 2, source: "builder" },
      documents: [{ id: "d1", name: "certificate.pdf" }],
      cover_note: "Hello",
      answers: [{ question: "Do you drive?", answer: "Yes" }],
      profile: snapshot,
    };
    api.post.mockImplementation((path: string) => Promise.resolve(path.endsWith("/preview") ? { data: preview } : { data: { id: "a1" } }));
    render(<ApplyForm options={options()} />);
    expect(screen.getByLabelText(/Uploaded CV/)).toBeDisabled();
    fireEvent.click(screen.getByLabelText("certificate.pdf"));
    fireEvent.change(screen.getByLabelText("Cover note (optional)"), { target: { value: "Hello" } });
    fireEvent.change(screen.getByLabelText("Do you drive?"), { target: { value: "Yes" } });
    fireEvent.submit(screen.getByRole("form", { name: "Application" }));

    expect(await screen.findByRole("heading", { name: "Check before sending" })).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/me/applications/preview", {
      posting_id: "p1",
      cv_version_id: "v1",
      document_ids: ["d1"],
      cover_note: "Hello",
      answers: ["Yes"],
    });
    expect(screen.getByText(/self-declared/)).toBeInTheDocument();
    expect(screen.getByText("Mwila Banda")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Send application" }));
    await waitFor(() => expect(navigation.router.push).toHaveBeenCalledWith("/app/talent/jobs/applications/a1?sent=1"));
  });

  it("shows the API's reason and lets the person go back to change things", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { posting: ["You have already applied for this opportunity."] }));
    render(<ApplyForm options={options()} />);
    fireEvent.submit(screen.getByRole("form", { name: "Application" }));
    expect(await screen.findByText("You have already applied for this opportunity.")).toBeInTheDocument();
  });

  it("asks for a saved CV first when there is none ready", () => {
    render(<ApplyForm options={options({ cv_versions: [] })} />);
    expect(screen.getByText("You need a saved CV to apply")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Go to My CVs" })).toHaveAttribute("href", "/app/talent/cvs");
  });
});

const mine = (over: Partial<MyApplication> = {}): MyApplication => ({
  id: "a1",
  interviews: [],
  status: "submitted",
  submitted_at: "2026-12-03T08:00:00Z",
  posting: { id: "p1", title: "Solar technician", type: "job", status: "published", organisation: "Copperbelt Solar Ltd" },
  cv: { title: "Technician CV", source: "builder" },
  documents: [{ id: "d1", name: "certificate.pdf" }],
  cover_note: null,
  answers: [],
  history: [{ status: "submitted", by: "applicant", at: "2026-12-03T08:00:00Z" }],
  views: [],
  terms_changed_at: [],
  can_withdraw: true,
  can_delete: false,
  ...over,
});

describe("MyApplicationActions (M3.5)", () => {
  it("withdraws only after confirming", async () => {
    api.post.mockResolvedValue({});
    render(<MyApplicationActions application={mine()} />);
    fireEvent.click(screen.getByRole("button", { name: "Withdraw…" }));
    fireEvent.click(screen.getByRole("button", { name: "Withdraw application" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/applications/a1/withdraw"));
  });

  it("downloads the applicant's own copies and deletes a withdrawn application", async () => {
    const open = vi.fn();
    api.post.mockResolvedValue({ data: { url: "https://api.example/file" } });
    api.delete.mockResolvedValue({});
    render(<MyApplicationActions application={mine({ status: "withdrawn", can_withdraw: false, can_delete: true })} open={open} />);
    fireEvent.click(screen.getByRole("button", { name: "Download certificate.pdf" }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/file"));
    expect(api.post).toHaveBeenCalledWith("/me/applications/a1/files", { resource: "document", document_id: "d1" });
    expect(screen.queryByRole("button", { name: "Withdraw…" })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Delete this withdrawn application" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/applications/a1"));
  });
});

const review = (over: Partial<ApplicantReview> = {}): ApplicantReview => ({
  id: "a1",
  interviews: [],
  status: "submitted",
  submitted_at: "2026-12-03T08:00:00Z",
  decided_at: null,
  anonymised: false,
  profile: snapshot,
  cv: { title: "Technician CV", source: "builder" },
  documents: [{ id: "d1", name: "certificate.pdf" }],
  cover_note: "Hello",
  answers: [{ question: "Do you drive?", answer: null }],
  history: [{ status: "submitted", by: "applicant", actor: null, at: "2026-12-03T08:00:00Z" }],
  notes: [],
  moves: ["under_review", "shortlisted", "unsuccessful"],
  ...over,
});

describe("ApplicantReviewPanel (M3.5)", () => {
  const base = "/employer/organisations/o1/postings/p1/applications/a1";

  it("opens files through recorded links, moves the status and adds notes", async () => {
    const open = vi.fn();
    api.post.mockImplementation((path: string) => Promise.resolve(path.endsWith("/files") ? { data: { url: "https://api.example/cv" } } : {}));
    render(<ApplicantReviewPanel base={base} application={review()} open={open} />);
    expect(screen.getByText(/self-declared/)).toBeInTheDocument();
    expect(screen.getByText("No answer")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /Open CV/ }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/cv"));
    expect(api.post).toHaveBeenCalledWith(`${base}/files`, { resource: "cv", document_id: null });

    fireEvent.click(screen.getByRole("button", { name: "Shortlist" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/status`, { status: "shortlisted" }));

    const form = screen.getByRole("form", { name: "New internal note" });
    fireEvent.change(within(form).getByRole("textbox"), { target: { value: "Strong candidate" } });
    fireEvent.submit(form);
    await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/notes`, { body: "Strong candidate" }));
  });

  it("an anonymised application shows only its status and history", () => {
    render(<ApplicantReviewPanel base={base} application={review({ anonymised: true, profile: null, cv: null, documents: [], cover_note: null, answers: [], moves: [] })} />);
    expect(screen.getByText(/anonymised under the retention rule/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Open CV/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("form", { name: "New internal note" })).not.toBeInTheDocument();
  });
});
