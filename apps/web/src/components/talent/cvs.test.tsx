import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import type { CvContent, CvSeries, CvsResponse } from "@/lib/auth/types";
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
const { CvsOverview, precheckCv } = await import("./cvs-overview");
const { CvEditor } = await import("./cv-editor");
const { CvPreview } = await import("./cv-preview");
const { CvVersions } = await import("./cv-versions");
const { CvUploaded, UPLOAD_POLL_MS } = await import("./cv-uploaded");

const draft = {
  contact: { show_email: false, show_location: false, phone: null },
  headline: "Network technician",
  summary: null,
  sections: (["experience", "education", "certifications", "skills", "languages", "projects", "links", "referees"] as const).map((key) => ({ key, include: true, exclude: [] })),
};

const series = (overrides: Partial<CvSeries> = {}): CvSeries => ({
  id: "cv1",
  title: "Network jobs",
  kind: "built",
  template: "classic",
  draft,
  pending_upload: null,
  versions: [],
  created_at: "2026-12-01T10:00:00Z",
  updated_at: "2026-12-01T10:00:00Z",
  ...overrides,
});

const content = (overrides: Partial<CvContent> = {}): CvContent => ({
  schema: 1,
  template: "classic",
  title: "Network jobs",
  contact: { name: "Chanda Mwale" },
  headline: "Network technician",
  summary: null,
  sections: [
    {
      key: "experience",
      title: "Experience",
      items: [{ id: "e1", type: "Internship", title: "IT intern", organisation: "ZESCO", location: null, start: "2024-01", end: "2024-06", current: false, description: null }],
    },
  ],
  ...overrides,
});

const version = (n: number, primary = false) => ({ id: `v${n}`, version_number: n, source: "built" as const, created_at: "2026-12-01T10:00:00Z", is_primary: primary });

const items = {
  experience: [{ id: "e1", label: "IT intern — ZESCO" }, { id: "e2", label: "Assistant — Airtel" }],
  education: [],
  certifications: [],
  skills: [],
  languages: [],
  projects: [],
  links: [],
  referees: [{ id: "r1", label: "Mrs Mutale Banda, ZESCO" }],
};

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
  uploadFile.mockReset();
  navigation.reset();
});
afterEach(() => vi.useRealTimers());

describe("My CVs overview (M2 Stage 7, D-094)", () => {
  const empty: CvsResponse = { data: [], meta: { limit: 10, primary_version_id: null } };

  it("creates a CV from the profile and opens its editor", async () => {
    api.post.mockResolvedValueOnce({ data: series({ id: "new" }) });
    render(<CvsOverview initial={empty} />);
    expect(screen.getByText("No CVs yet")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Create a CV from my profile" }));
    fireEvent.change(screen.getByLabelText("Title"), { target: { value: "Retail jobs" } });
    fireEvent.click(screen.getByRole("radio", { name: /Modern/ }));
    fireEvent.click(screen.getByRole("button", { name: "Create CV" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/cvs", { title: "Retail jobs", template: "modern" }));
    expect(navigation.router.push).toHaveBeenCalledWith("/app/talent/cvs/new");
  });

  it("uploads a PDF or DOCX with its title and refuses other files before sending", async () => {
    uploadFile.mockResolvedValueOnce({ data: series({ id: "u1", kind: "uploaded", template: null, draft: null, pending_upload: { name: "cv.pdf", type: "pdf", status: "pending" } }) });
    render(<CvsOverview initial={empty} />);
    fireEvent.click(screen.getByRole("button", { name: "Upload a CV" }));
    fireEvent.change(screen.getByLabelText("Title"), { target: { value: "My CV" } });
    const input = screen.getByLabelText(/File \(PDF or Word DOCX/);
    fireEvent.change(input, { target: { files: [new File(["x"], "cv.doc")] } });
    fireEvent.click(screen.getByRole("button", { name: "Upload CV" }));
    expect(await screen.findByText("Choose a PDF or Word (DOCX) file.")).toBeInTheDocument();
    expect(uploadFile).not.toHaveBeenCalled();

    fireEvent.change(input, { target: { files: [new File(["%PDF-1.4"], "cv.pdf")] } });
    fireEvent.click(screen.getByRole("button", { name: "Upload CV" }));
    await waitFor(() => expect(uploadFile).toHaveBeenCalledWith("/me/cvs/upload", expect.any(File), { extra: { title: "My CV" } }));
    expect(await screen.findByText(/becomes a version once it has passed the security check/)).toBeInTheDocument();
    expect(screen.getByText("Latest file: cv.pdf — Checking for security…")).toBeInTheDocument();
  });

  it("stops at the limit, marks the primary CV and deletes after confirmation", async () => {
    api.delete.mockResolvedValueOnce(undefined);
    const full: CvsResponse = { data: Array.from({ length: 10 }, (_, i) => series({ id: `c${i}`, title: `CV ${i}`, versions: i === 0 ? [version(1, true)] : [] })), meta: { limit: 10, primary_version_id: "v1" } };
    render(<CvsOverview initial={full} />);
    expect(screen.getByRole("button", { name: "Create a CV from my profile" })).toBeDisabled();
    expect(within(screen.getAllByRole("listitem")[0]).getByText("Primary CV")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Delete CV 3" }));
    fireEvent.click(within(screen.getByRole("group", { name: "Confirm deleting CV 3" })).getByRole("button", { name: "Delete" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/cvs/c3"));
    expect(await screen.findByText("CV 3 was deleted.")).toBeInTheDocument();
  });

  it("checks CV files by type and size", () => {
    expect(precheckCv(new File(["x"], "cv.docx"))).toBeNull();
    expect(precheckCv(new File(["x"], "cv.docm"))).toBe("Choose a PDF or Word (DOCX) file.");
    expect(precheckCv(new File([new Uint8Array(5 * 1024 * 1024 + 1)], "big.pdf"))).toBe("The file must be 5 MB or smaller.");
  });
});

describe("CV editor (M2 Stage 7)", () => {
  it("saves choices, refreshes the preview and saves a new version", async () => {
    api.patch.mockResolvedValueOnce({ data: series() });
    api.get.mockResolvedValueOnce({ data: content({ contact: { name: "Chanda Mwale", email: "c@example.org" } }) });
    api.post.mockResolvedValueOnce({ data: version(1) });
    render(<CvEditor cv={series()} items={items} initialPreview={content()} />);

    fireEvent.click(screen.getByRole("checkbox", { name: "Show my email address" }));
    fireEvent.click(screen.getByRole("checkbox", { name: "Assistant — Airtel" }));
    fireEvent.click(screen.getByRole("button", { name: "Save as new version" }));

    await waitFor(() => expect(api.patch).toHaveBeenCalled());
    const sent = api.patch.mock.calls[0][1] as { draft: typeof draft };
    expect(sent.draft.contact.show_email).toBe(true);
    expect(sent.draft.sections[0].exclude).toEqual(["e2"]);
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/cvs/cv1/versions"));
    expect(await screen.findByText("Version 1 saved. It will not change when you edit your profile.")).toBeInTheDocument();
    expect(within(screen.getByRole("article", { name: "CV preview" })).getByText("c@example.org")).toBeInTheDocument();
    expect(within(screen.getByRole("list", { name: "Saved versions" })).getByText("Version 1")).toBeInTheDocument();
  });

  it("reorders sections and shows phone validation from the server", async () => {
    api.patch.mockRejectedValueOnce(new ApiError(422, "Invalid", { "draft.contact.phone": ["Enter a phone number with digits only, for example +260 97 1234567."] }));
    render(<CvEditor cv={series()} items={items} initialPreview={content()} />);
    fireEvent.click(screen.getByRole("button", { name: "Move Education up" }));
    fireEvent.change(screen.getByLabelText(/Phone number/), { target: { value: "abc" } });
    fireEvent.click(screen.getByRole("button", { name: "Save changes" }));
    expect(await screen.findByText("Enter a phone number with digits only, for example +260 97 1234567.")).toBeInTheDocument();
    const sent = api.patch.mock.calls[0][1] as { draft: typeof draft };
    expect(sent.draft.sections.slice(0, 2).map((s) => s.key)).toEqual(["education", "experience"]);
  });
});

describe("CV preview and versions", () => {
  it("renders values as text and never a photo", () => {
    render(<CvPreview content={content({ contact: { name: '<img src="x" onerror="alert(1)">' }, summary: "<b>Hi</b>" })} />);
    const preview = screen.getByRole("article", { name: "CV preview" });
    expect(within(preview).getByText('<img src="x" onerror="alert(1)">')).toBeInTheDocument();
    expect(within(preview).getByText("<b>Hi</b>")).toBeInTheDocument();
    expect(preview.querySelector("img")).toBeNull();
    expect(within(preview).getByText("Internship · Jan 2024 – Jun 2024")).toBeInTheDocument();
  });

  it("downloads, makes primary and explains deleting the primary", async () => {
    const open = vi.fn();
    const onChange = vi.fn();
    api.post.mockResolvedValueOnce({ data: { url: "http://localhost:8000/api/v1/cvs/cv1/versions/2/content?signature=x" } });
    api.put.mockResolvedValueOnce({ data: { primary_version_id: "v2" } });
    api.delete.mockResolvedValueOnce({ data: { primary_cleared: true, message: "This was your primary CV. You have no primary CV until you choose one." } });
    render(<CvVersions cvId="cv1" versions={[version(2), version(1, true)]} onChange={onChange} open={open} />);

    fireEvent.click(screen.getByRole("button", { name: "Download version 2" }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("http://localhost:8000/api/v1/cvs/cv1/versions/2/content?signature=x"));
    fireEvent.click(screen.getByRole("button", { name: "Make version 2 my primary CV" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/cvs/cv1/versions/2/primary"));
    fireEvent.click(screen.getByRole("button", { name: "Delete version 1" }));
    fireEvent.click(within(screen.getByRole("group", { name: "Confirm deleting version 1" })).getByRole("button", { name: "Delete" }));
    expect(await screen.findByText("This was your primary CV. You have no primary CV until you choose one.")).toBeInTheDocument();
  });
});

describe("Uploaded CV", () => {
  it("polls while the file is checked and announces when it becomes a version", async () => {
    vi.useFakeTimers();
    api.get.mockResolvedValue({ data: series({ kind: "uploaded", template: null, draft: null, pending_upload: null, versions: [version(1)] }) });
    render(<CvUploaded initial={series({ kind: "uploaded", template: null, draft: null, pending_upload: { name: "cv.docx", type: "docx", status: "pending" } })} />);
    expect(screen.getByRole("button", { name: "Checking the latest file…" })).toBeDisabled();
    await act(async () => {
      await vi.advanceTimersByTimeAsync(UPLOAD_POLL_MS);
    });
    expect(api.get).toHaveBeenCalledWith("/me/cvs/cv1");
    expect(screen.getByRole("status", { name: "CV upload status" })).toHaveTextContent("The file passed the security check and was saved as a new version.");
    expect(screen.getByText("Version 1")).toBeInTheDocument();
  });
});

describe("Referees (M2 Stage 7.6, D-096)", () => {
  it("shows References available on request instead of names when chosen", async () => {
    api.patch.mockResolvedValueOnce({ data: series() });
    api.get.mockResolvedValueOnce({ data: content({ sections: [{ key: "referees", title: "Referees", on_request: true, items: [] }] }) });
    render(<CvEditor cv={series()} items={items} initialPreview={content()} />);
    expect(screen.getByRole("checkbox", { name: "Mrs Mutale Banda, ZESCO" })).toBeInTheDocument();
    fireEvent.click(screen.getByRole("checkbox", { name: /References available on request/ }));
    expect(screen.queryByRole("checkbox", { name: "Mrs Mutale Banda, ZESCO" })).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Save changes" }));
    await waitFor(() => expect(api.patch).toHaveBeenCalled());
    expect((api.patch.mock.calls[0][1] as { draft: { references_on_request: boolean } }).draft.references_on_request).toBe(true);
    expect(await within(screen.getByRole("article", { name: "CV preview" })).findByText("References available on request.")).toBeInTheDocument();
  });
});
