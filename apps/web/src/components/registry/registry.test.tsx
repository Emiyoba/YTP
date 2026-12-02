import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { MyRegistryAccess, RegistryProfileView } from "@/lib/auth/types";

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
const { RegistryWorkspace } = await import("./registry-workspace");
const { DataDownload, RegistryAccessHistory } = await import("@/components/talent/registry-access-history");

const profile = (documents?: RegistryProfileView["documents"]): RegistryProfileView => ({
  user_id: "u1",
  name: "Chanda Mwila",
  account_status: "active",
  joined: "2026-11",
  profile: { category: "graduate", headline: "Data analyst", bio: null, province: "Copperbelt", town: null, availability: "immediately", visibility: "private" },
  sections: { skills: [{ id: "s1", name: "Excel", proficiency: "Advanced" }], experience: [] },
  documents,
});

function giveReason() {
  fireEvent.change(screen.getByLabelText("Category"), { target: { value: "verification" } });
  fireEvent.change(screen.getByLabelText("Reason"), { target: { value: "Checking the certificate for the bursary." } });
}

describe("RegistryWorkspace (M2 Stage 8, D-098)", () => {
  beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

  it("sends the reason with the search and the profile access, and shows the server's reasons", async () => {
    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid", { reason_category: ["The reason category field is required."], reason: ["The reason field is required."] }));
    api.post.mockResolvedValueOnce({ data: [{ id: "u1", name: "Chanda Mwila", province: "Copperbelt", joined: "2026-11" }] });
    api.post.mockResolvedValueOnce({ data: profile() });
    render(<RegistryWorkspace canOpenDocuments={false} />);

    fireEvent.change(screen.getByLabelText("Name or exact email address"), { target: { value: "Chanda" } });
    fireEvent.click(screen.getByRole("button", { name: "Search" }));
    expect(await screen.findByText("The reason field is required.")).toBeInTheDocument();
    expect(screen.getByLabelText("Reason")).toHaveAttribute("aria-invalid", "true");

    giveReason();
    fireEvent.click(screen.getByRole("button", { name: "Search" }));
    const reason = { reason_category: "verification", reason: "Checking the certificate for the bursary." };
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith("/admin/registry/search", { query: "Chanda", ...reason }));
    fireEvent.click(within(await screen.findByRole("list", { name: "Search results" })).getByRole("button", { name: "Open profile of Chanda Mwila" }));
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith("/admin/registry/u1/profile-access", reason));
    expect(await screen.findByRole("heading", { name: "Chanda Mwila" })).toBeInTheDocument();
    expect(screen.getByText("Excel")).toBeInTheDocument();
    expect(screen.queryByText("Supporting documents")).toBeNull();
  });

  it("opens a document only for verification staff and explains refusals", async () => {
    const open = vi.fn();
    api.post.mockResolvedValueOnce({ data: [{ id: "u1", name: "Chanda Mwila", province: null, joined: "2026-11" }] });
    api.post.mockResolvedValueOnce({ data: profile([{ id: "d1", name: "Grade 12.pdf", type: "pdf", size_bytes: 10, uploaded_at: "2026-11-30T10:00:00Z" }]) });
    api.post.mockResolvedValueOnce({ data: { url: "https://api.example/doc?signature=x" } });
    api.post.mockRejectedValueOnce(new ApiError(403, "Forbidden", {}));
    render(<RegistryWorkspace canOpenDocuments open={open} />);
    giveReason();
    fireEvent.change(screen.getByLabelText("Name or exact email address"), { target: { value: "Chanda" } });
    fireEvent.click(screen.getByRole("button", { name: "Search" }));
    fireEvent.click(await screen.findByRole("button", { name: "Open profile of Chanda Mwila" }));
    fireEvent.click(await screen.findByRole("button", { name: "Open document Grade 12.pdf" }));
    await waitFor(() => expect(open).toHaveBeenCalledWith("https://api.example/doc?signature=x"));

    fireEvent.click(screen.getByRole("button", { name: "Open document Grade 12.pdf" }));
    expect(await screen.findByText("Your role does not allow this. The attempt has been recorded.")).toBeInTheDocument();
  });
});

describe("Access history and data download (M2 Stage 8)", () => {
  beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

  const entry = (over: Partial<MyRegistryAccess> = {}): MyRegistryAccess => ({
    id: "a1",
    role: "Verification Officer",
    resource: "Your profile",
    resource_type: "profile",
    reason_category: "Verification",
    reason: "Checking the certificate.",
    accessed_at: "2026-12-02T10:00:00Z",
    ...over,
  });

  it("lists each access by role, time and reason", () => {
    render(<RegistryAccessHistory entries={[entry(), entry({ id: "a2", resource: "Grade 12.pdf", resource_type: "document" })]} total={2} />);
    const list = screen.getByRole("list", { name: "Registry access to your data" });
    expect(within(list).getByText("Verification Officer opened your profile")).toBeInTheDocument();
    expect(within(list).getByText("Grade 12.pdf")).toBeInTheDocument();
    expect(within(list).getAllByText("Reason: Checking the certificate.")).toHaveLength(2);
  });

  it("says when no one has accessed the profile", () => {
    render(<RegistryAccessHistory entries={[]} total={0} />);
    expect(screen.getByText("No one from the registry has accessed your profile or documents.")).toBeInTheDocument();
  });

  it("downloads the data file and announces the result", async () => {
    const save = vi.fn();
    api.get.mockResolvedValueOnce({ format: "ytp-data-export/1", account: { email: "a@example.org" } });
    render(<DataDownload save={save} />);
    fireEvent.click(screen.getByRole("button", { name: "Download my data" }));
    expect(await screen.findByText("Your data file has been downloaded.")).toBeInTheDocument();
    expect(api.get).toHaveBeenCalledWith("/me/data-export");
    expect(save.mock.calls[0][0]).toMatch(/^my-ytp-data-\d{4}-\d{2}-\d{2}\.json$/);
    expect(JSON.parse(save.mock.calls[0][1] as string).format).toBe("ytp-data-export/1");
  });
});
