import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { OrganisationReview, VerificationOverview } from "@/lib/auth/types";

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
const uploadFile = vi.fn();
vi.mock("@/lib/upload", () => ({ uploadFile: (...a: unknown[]) => uploadFile(...a) }));

const { ApiError } = await import("@/lib/api-client");
const { VerificationPanel } = await import("./verification-panel");
const { VerificationBadge } = await import("./verification-badge");
const { OrganisationReviewPanel } = await import("../admin/organisation-review");

const overview = (over: Partial<VerificationOverview> = {}): VerificationOverview => ({
  status: "unverified",
  verified_at: null,
  expires_at: null,
  locked: false,
  can_submit: true,
  checklist: [
    { kind: "pacra_certificate", label: "PACRA certificate", required: true, provided: true },
    { kind: "zra_tpin", label: "ZRA TPIN certificate", required: true, provided: false },
    { kind: "other", label: "Other supporting document", required: false, provided: false },
  ],
  evidence: [{ id: "e1", kind: "pacra_certificate", kind_label: "PACRA certificate", name: "pacra.pdf", size_bytes: 1000, status: "clean", uploaded_at: "2026-12-03T08:00:00Z" }],
  request: null,
  history: [],
  declaration: "I confirm that I am authorised to act for this organisation.",
  max_files: 8,
  ...over,
});

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
  uploadFile.mockReset();
});

describe("VerificationPanel (M3.2)", () => {
  it("shows the checklist, what is still needed, and uploads a file with its kind", async () => {
    uploadFile.mockResolvedValue({});
    render(<VerificationPanel organisationId="o1" overview={overview()} isOwner />);
    expect(screen.getByText("Not verified")).toBeInTheDocument();
    expect(screen.getByText(/Still needed: ZRA TPIN certificate/)).toBeInTheDocument();
    expect(screen.getByText(/ZRA TPIN certificate/, { selector: "li span" })).toHaveTextContent("still needed");

    const form = screen.getByRole("form", { name: "Upload a document" });
    fireEvent.change(within(form).getByLabelText("What is this document?"), { target: { value: "zra_tpin" } });
    const file = new File(["%PDF-1.4"], "tpin.pdf", { type: "application/pdf" });
    fireEvent.change(within(form).getByLabelText("File"), { target: { files: [file] } });
    fireEvent.submit(form);
    await waitFor(() => expect(uploadFile).toHaveBeenCalledWith("/employer/organisations/o1/verification/evidence", file, { extra: { kind: "zra_tpin" } }));
    expect(await screen.findByText(/It is being checked for security/)).toBeInTheDocument();
    expect(navigation.router.refresh).toHaveBeenCalled();
  });

  it("refuses the wrong file type before uploading", () => {
    render(<VerificationPanel organisationId="o1" overview={overview()} isOwner />);
    const form = screen.getByRole("form", { name: "Upload a document" });
    fireEvent.change(within(form).getByLabelText("File"), { target: { files: [new File(["x"], "virus.exe")] } });
    fireEvent.submit(form);
    expect(screen.getByText("Choose a PDF, JPG or PNG file of 5 MB or less.")).toBeInTheDocument();
    expect(uploadFile).not.toHaveBeenCalled();
  });

  it("submits with the representative and declaration, and shows the API's reason when refused", async () => {
    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid", { evidence: ["Add the missing documents: ZRA TPIN certificate."] }));
    render(<VerificationPanel organisationId="o1" overview={overview()} isOwner />);
    const form = screen.getByRole("form", { name: "Submit for verification" });
    fireEvent.change(within(form).getByLabelText("Your full name"), { target: { value: "Enock Miyoba" } });
    fireEvent.change(within(form).getByLabelText("Your position in the organisation"), { target: { value: "Director" } });
    fireEvent.click(within(form).getByLabelText(/I confirm that I am authorised/));
    fireEvent.submit(form);
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/verification", {
        representative_name: "Enock Miyoba",
        representative_position: "Director",
        declaration: true,
      }),
    );
    expect(await screen.findByText("Add the missing documents: ZRA TPIN certificate.")).toBeInTheDocument();
  });

  it("while pending, documents are fixed and the owner can withdraw", async () => {
    api.delete.mockResolvedValue({});
    render(
      <VerificationPanel
        organisationId="o1"
        isOwner
        overview={overview({
          status: "pending",
          locked: true,
          can_submit: false,
          request: { id: "r1", status: "pending", representative_name: "Enock Miyoba", representative_position: "Director", submitted_at: "2026-12-03T08:00:00Z", decided_at: null, decision_reason: null },
        })}
      />,
    );
    expect(screen.queryByRole("form", { name: "Upload a document" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Remove/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("form", { name: "Submit for verification" })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Withdraw the request" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/employer/organisations/o1/verification"));
  });

  it("shows the YTP note when changes are requested, and recruiters see no documents", () => {
    render(
      <VerificationPanel
        organisationId="o1"
        isOwner={false}
        overview={overview({
          status: "changes_requested",
          can_submit: false,
          evidence: [],
          request: { id: "r1", status: "changes_requested", representative_name: null, representative_position: null, submitted_at: "2026-12-03T08:00:00Z", decided_at: "2026-12-03T09:00:00Z", decision_reason: "The TPIN certificate is unreadable." },
          history: [{ from: "pending", to: "changes_requested", at: "2026-12-03T09:00:00Z", reason: "The TPIN certificate is unreadable." }],
        })}
      />,
    );
    expect(screen.getAllByText("The TPIN certificate is unreadable.")).toHaveLength(2);
    expect(screen.getByText("Only owners can see and manage the documents.")).toBeInTheDocument();
    expect(screen.queryByRole("form", { name: "Submit for verification" })).not.toBeInTheDocument();
  });

  it("downloads a checked file through a signed link", async () => {
    const open = vi.fn();
    api.post.mockResolvedValue({ data: { url: "https://api.example/signed" } });
    render(<VerificationPanel organisationId="o1" overview={overview()} isOwner open={open} />);
    fireEvent.click(screen.getByRole("button", { name: /Downloads*pacra.pdf/ }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/signed"));
    expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/verification/evidence/e1/download");
  });
});

describe("VerificationBadge (M3.2)", () => {
  it("publicly shows only a current verification with its date", () => {
    const { rerender, container } = render(<VerificationBadge publicOnly verification={{ status: "pending", verified_at: null, expires_at: null }} />);
    expect(container).toBeEmptyDOMElement();
    rerender(<VerificationBadge publicOnly verification={{ status: "verified", verified_at: "2026-12-03T08:00:00Z", expires_at: "2027-12-03T08:00:00Z" }} />);
    expect(screen.getByText("Verified organisation · since 3 Dec 2026")).toBeInTheDocument();
  });
});

const review = (over: Partial<OrganisationReview> = {}): OrganisationReview => ({
  organisation: {
    id: "o1",
    name: "Copperbelt Solar Ltd",
    type: "company",
    description: null,
    industry: null,
    province: null,
    town: "Kitwe",
    website: null,
    contact_email: "hiring@solar.example",
    contact_phone: null,
    logo: null,
    verification: { status: "pending", verified_at: null, expires_at: null },
    created_at: "2026-12-01T08:00:00Z",
  },
  owners: [{ name: "Enock Miyoba", email: "enock@solar.example", joined_at: "2026-12-01T08:00:00Z" }],
  members_count: 1,
  is_member: false,
  checklist: [{ kind: "pacra_certificate", label: "PACRA certificate" }],
  request: {
    id: "r1",
    status: "pending",
    representative_name: "Enock Miyoba",
    representative_position: "Director",
    declaration: "I confirm.",
    submitted_by: { name: "Enock Miyoba", email: "enock@solar.example" },
    submitted_at: "2026-12-03T08:00:00Z",
    decided_at: null,
    decision_reason: null,
    reviewer: null,
  },
  evidence: [{ id: "e1", kind: "pacra_certificate", kind_label: "PACRA certificate", name: "pacra.pdf", status: "clean" }],
  history: [],
  ...over,
});

describe("OrganisationReviewPanel (M3.2)", () => {
  it("opens a document through a recorded link and records a decision with a reason", async () => {
    const open = vi.fn();
    api.post.mockImplementation((path: string) =>
      Promise.resolve(path.endsWith("/access") ? { data: { url: "https://api.example/file" } } : { data: {} }),
    );
    render(<OrganisationReviewPanel review={review()} open={open} />);
    fireEvent.click(screen.getByRole("button", { name: /Opens*pacra.pdf/ }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/file"));
    expect(api.post).toHaveBeenCalledWith("/admin/organisations/o1/evidence/e1/access");

    const form = screen.getByRole("form", { name: "Decision" });
    fireEvent.click(within(form).getByLabelText("Ask for changes"));
    fireEvent.change(within(form).getByLabelText("Reason"), { target: { value: "The TPIN is unreadable." } });
    fireEvent.submit(form);
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/organisations/o1/verification/decision", {
        request_id: "r1",
        decision: "changes_requested",
        reason: "The TPIN is unreadable.",
      }),
    );
    expect(await screen.findByText("Decision recorded.")).toBeInTheDocument();
  });

  it("a member of the organisation sees a conflict notice instead of the decision form", () => {
    render(<OrganisationReviewPanel review={review({ is_member: true })} />);
    expect(screen.queryByRole("form", { name: "Decision" })).not.toBeInTheDocument();
    expect(screen.getByText(/you cannot decide on it/)).toBeInTheDocument();
  });
});
