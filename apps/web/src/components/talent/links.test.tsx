import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { LinkRecord } from "@/lib/auth/types";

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
const { LinksManager, linkKinds } = await import("./links-manager");

const link = (id: string, label: string, overrides: Partial<LinkRecord> = {}): LinkRecord => ({
  id,
  kind: "github",
  label,
  url: "https://github.com/someone",
  position: 0,
  ...overrides,
});

describe("LinksManager (Stage 5.3, D-084)", () => {
  beforeEach(() => {
    Object.values(api).forEach((fn) => fn.mockReset());
  });

  it("offers the five link kinds", () => {
    expect(linkKinds.map((k) => k.value)).toEqual(["portfolio", "linkedin", "github", "website", "other"]);
  });

  it("renders links in a new tab with noopener noreferrer nofollow", () => {
    render(<LinksManager initial={[link("a", "My code")]} limit={10} />);
    const a = screen.getByRole("link", { name: "My code on github.com (opens in a new tab)" });
    expect(a).toHaveAttribute("href", "https://github.com/someone");
    expect(a).toHaveAttribute("target", "_blank");
    expect(a).toHaveAttribute("rel", "noopener noreferrer nofollow");
  });

  it("never makes a non-https stored value clickable", () => {
    render(<LinksManager initial={[link("a", "Bad", { url: "javascript:alert(1)" })]} limit={10} />);
    expect(screen.queryByRole("link")).toBeNull();
  });

  it("saves and shows server-side URL errors", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { url: ["Enter a full web address starting with https://"] }));
    render(<LinksManager initial={[]} limit={10} />);
    fireEvent.click(screen.getByRole("button", { name: "Add link" }));
    fireEvent.change(screen.getByLabelText("Kind of link"), { target: { value: "portfolio" } });
    fireEvent.change(screen.getByLabelText(/^Label/), { target: { value: "Designs" } });
    fireEvent.change(screen.getByLabelText(/^Web address/), { target: { value: "http://example.org" } });
    fireEvent.click(screen.getByRole("button", { name: "Save link" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/talent/links", { kind: "portfolio", label: "Designs", url: "http://example.org" }));
    expect(await screen.findByText("Enter a full web address starting with https://")).toBeInTheDocument();
  });

  it("limits labels to 80 characters and disables adding at the limit", () => {
    const { unmount } = render(<LinksManager initial={[]} limit={10} />);
    fireEvent.click(screen.getByRole("button", { name: "Add link" }));
    expect(screen.getByLabelText(/^Label/)).toHaveAttribute("maxLength", "80");
    unmount();
    render(<LinksManager initial={[link("a", "One")]} limit={1} />);
    expect(screen.getByRole("button", { name: "Add link" })).toBeDisabled();
  });

  it("reorders with the exact set of ids", async () => {
    api.put.mockResolvedValue({ data: [link("b", "Second"), link("a", "First")] });
    render(<LinksManager initial={[link("a", "First"), link("b", "Second")]} limit={10} />);
    fireEvent.click(screen.getByRole("button", { name: "Move down: First" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/links/order", { ids: ["b", "a"] }));
    expect(within(screen.getByRole("list", { name: "Your links" })).getAllByRole("listitem")[0]).toHaveTextContent("Second");
  });
});
