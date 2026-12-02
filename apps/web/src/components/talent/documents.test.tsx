import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import type { DocumentItem, DocumentsResponse, EvidenceItem } from "@/lib/auth/types";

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
const { DocumentsManager, POLL_MS } = await import("./documents-manager");
const { SupportingDocuments } = await import("./supporting-documents");

const doc = (id: string, name: string, overrides: Partial<DocumentItem> = {}): DocumentItem => ({
  id,
  name,
  type: "pdf",
  size_bytes: 120_000,
  status: "clean",
  uploaded_at: "2026-12-01T10:00:00Z",
  checked_at: "2026-12-01T10:01:00Z",
  used_in: [],
  ...overrides,
});

const response = (data: DocumentItem[], meta: Partial<DocumentsResponse["meta"]> = {}): DocumentsResponse => ({
  data,
  meta: { used_bytes: 120_000, limit_bytes: 50 * 1024 * 1024, scanner_available: true, ...meta },
});

describe("DocumentsManager (M2 Stage 6.4, D-038, D-088)", () => {
  beforeEach(() => {
    Object.values(api).forEach((fn) => fn.mockReset());
    uploadFile.mockReset();
  });
  afterEach(() => vi.useRealTimers());

  it("shows each status in plain words and offers download only for clean files", () => {
    render(
      <DocumentsManager
        initial={response([
          doc("a", "diploma.pdf"),
          doc("b", "transcript.pdf", { status: "pending", checked_at: null }),
          doc("c", "letter.pdf", { status: "failed", checked_at: null }),
          doc("d", "bad.pdf", { status: "infected" }),
        ])}
      />,
    );
    const items = screen.getAllByRole("listitem");
    expect(within(items[0]).getByText("Ready")).toBeInTheDocument();
    expect(within(items[0]).getByRole("button", { name: "Download diploma.pdf" })).toBeInTheDocument();
    expect(within(items[1]).getByText("Checking for security…")).toBeInTheDocument();
    expect(within(items[1]).queryByRole("button", { name: /Download/ })).toBeNull();
    expect(within(items[2]).getByText("Could not be checked")).toBeInTheDocument();
    expect(within(items[2]).getByRole("button", { name: "Check letter.pdf again" })).toBeInTheDocument();
    expect(within(items[2]).queryByRole("button", { name: /Download/ })).toBeNull();
    expect(within(items[3]).getByText("This file failed the security check and was removed.")).toBeInTheDocument();
    expect(within(items[3]).queryByRole("button", { name: /Download/ })).toBeNull();
  });

  it("refuses unsupported or oversized files before uploading", async () => {
    render(<DocumentsManager initial={response([])} />);
    const input = document.getElementById("document-file") as HTMLInputElement;
    fireEvent.change(input, { target: { files: [new File(["x"], "setup.exe")] } });
    expect(await screen.findByText("Choose a PDF, JPG or PNG file.")).toBeInTheDocument();
    const big = new File([new Uint8Array(5 * 1024 * 1024 + 1)], "big.pdf");
    fireEvent.change(input, { target: { files: [big] } });
    expect(await screen.findByText("The file must be 5 MB or smaller.")).toBeInTheDocument();
    expect(uploadFile).not.toHaveBeenCalled();
  });

  it("uploads, lists the file as being checked and shows the server's reason on refusal", async () => {
    uploadFile.mockResolvedValueOnce({ data: doc("n", "cert.pdf", { status: "pending", checked_at: null }) });
    render(<DocumentsManager initial={response([])} />);
    const input = document.getElementById("document-file") as HTMLInputElement;
    fireEvent.change(input, { target: { files: [new File(["%PDF-1.4"], "cert.pdf")] } });
    expect(await screen.findByText("cert.pdf was uploaded. It is being checked for security.")).toBeInTheDocument();
    expect(uploadFile).toHaveBeenCalledWith("/me/documents", expect.any(File), expect.anything());
    expect(screen.getByText("Checking for security…")).toBeInTheDocument();

    uploadFile.mockRejectedValueOnce(new ApiError(422, "Invalid", { file: ["Choose a PDF, JPG or PNG file. The file's contents must match its type."] }));
    fireEvent.change(input, { target: { files: [new File(["MZ"], "fake.pdf")] } });
    expect(await screen.findByText("Choose a PDF, JPG or PNG file. The file's contents must match its type.")).toBeInTheDocument();
  });

  it("polls while a file is pending and announces the result", async () => {
    vi.useFakeTimers();
    api.get.mockResolvedValue(response([doc("b", "transcript.pdf")]));
    render(<DocumentsManager initial={response([doc("b", "transcript.pdf", { status: "pending", checked_at: null })])} />);
    await act(async () => {
      await vi.advanceTimersByTimeAsync(POLL_MS);
    });
    expect(api.get).toHaveBeenCalledWith("/me/documents");
    expect(screen.getByRole("status", { name: "Document status updates" })).toHaveTextContent("transcript.pdf: Ready");
  });

  it("tells the owner when security checks are delayed", () => {
    render(<DocumentsManager initial={response([], { scanner_available: false })} />);
    expect(screen.getByText(/Security checks are delayed/)).toBeInTheDocument();
  });

  it("downloads through a signed link and deletes after confirmation", async () => {
    const assign = vi.fn();
    Object.defineProperty(window, "location", { value: { ...window.location, assign }, writable: true });
    api.post.mockResolvedValueOnce({ data: { url: "http://localhost:8000/api/v1/documents/a/content?signature=x", expires_at: "x" } });
    api.delete.mockResolvedValueOnce(undefined);
    render(<DocumentsManager initial={response([doc("a", "diploma.pdf")])} />);

    fireEvent.click(screen.getByRole("button", { name: "Download diploma.pdf" }));
    await waitFor(() => expect(assign).toHaveBeenCalledWith("http://localhost:8000/api/v1/documents/a/content?signature=x"));
    expect(api.post).toHaveBeenCalledWith("/me/documents/a/download");

    fireEvent.click(screen.getByRole("button", { name: "Delete diploma.pdf" }));
    fireEvent.click(within(screen.getByRole("group", { name: "Confirm deleting diploma.pdf" })).getByRole("button", { name: "Delete" }));
    expect(await screen.findByText("diploma.pdf was deleted.")).toBeInTheDocument();
    expect(api.delete).toHaveBeenCalledWith("/me/documents/a");
  });

  it("explains where a document is used when deletion is refused", async () => {
    api.delete.mockRejectedValueOnce(new ApiError(409, "This document is attached to your profile. Remove it from these records first."));
    render(<DocumentsManager initial={response([doc("a", "diploma.pdf", { used_in: [{ record_type: "education", record_id: "r1" }] })])} />);
    fireEvent.click(screen.getByRole("button", { name: "Delete diploma.pdf" }));
    fireEvent.click(within(screen.getByRole("group", { name: "Confirm deleting diploma.pdf" })).getByRole("button", { name: "Delete" }));
    expect(await screen.findByText(/Remove it from these records first\. Attached to: Education\./)).toBeInTheDocument();
  });
});

const evidence = (id: string, name: string): EvidenceItem => ({
  document_id: id,
  name,
  type: "pdf",
  size_bytes: 1000,
  status: "clean",
  attached_at: "2026-12-01T10:00:00Z",
});

describe("SupportingDocuments (M2 Stage 6.3/6.4)", () => {
  beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

  it("offers only clean documents that are not attached yet, and attaches", async () => {
    api.get.mockResolvedValueOnce(
      response([doc("a", "diploma.pdf"), doc("b", "pending.pdf", { status: "pending" }), doc("c", "already.pdf")]),
    );
    api.put.mockResolvedValueOnce({ data: [evidence("c", "already.pdf"), evidence("a", "diploma.pdf")] });
    render(<SupportingDocuments collection="education" recordId="r1" recordLabel="BSc" initial={[evidence("c", "already.pdf")]} />);

    fireEvent.click(screen.getByRole("button", { name: "Attach a document to BSc" }));
    const select = await screen.findByLabelText("Document to attach");
    expect(within(select).getAllByRole("option").map((o) => o.textContent)).toEqual(["diploma.pdf"]);
    fireEvent.click(screen.getByRole("button", { name: "Attach" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/education/r1/evidence/a"));
    expect(await screen.findByText("diploma.pdf")).toBeInTheDocument();
  });

  it("points to Documents when nothing is ready to attach, and removes attachments", async () => {
    api.get.mockResolvedValueOnce(response([doc("b", "pending.pdf", { status: "pending" })]));
    api.delete.mockResolvedValueOnce(undefined);
    render(<SupportingDocuments collection="projects" recordId="p1" recordLabel="Solar monitor" initial={[evidence("c", "photo.pdf")]} />);

    fireEvent.click(screen.getByRole("button", { name: "Attach a document to Solar monitor" }));
    expect(await screen.findByRole("link", { name: "Upload one in Documents" })).toHaveAttribute("href", "/app/talent/profile/documents");

    fireEvent.click(screen.getByRole("button", { name: "Remove photo.pdf from Solar monitor" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/talent/projects/p1/evidence/c"));
    expect(await screen.findByText("None attached.")).toBeInTheDocument();
  });

  it("hides the attach button at five documents", () => {
    render(
      <SupportingDocuments
        collection="certifications"
        recordId="c1"
        recordLabel="CCNA"
        initial={["1", "2", "3", "4", "5"].map((n) => evidence(n, `f${n}.pdf`))}
      />,
    );
    expect(screen.queryByRole("button", { name: /Attach a document/ })).toBeNull();
  });
});
