import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { OwnerAppeal } from "@/lib/auth/types";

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
const refresh = vi.fn();
let pathname = "/app/talent/profile/reviews";
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh, push: vi.fn() }), usePathname: () => pathname }));

const { ApiError } = await import("@/lib/api-client");
const { ReviewsList } = await import("./reviews-list");
const { ProfileSections } = await import("./profile-sections");
const { formatDate } = await import("@/lib/talent-labels");

const AS_OF = "2026-11-30T10:15:04Z";
const appeal = (overrides: Partial<OwnerAppeal> = {}): OwnerAppeal => ({
  id: "ap-1",
  case_reference: "MOD-7K3Q9X",
  entry_type: "skill",
  entry_removed: false,
  wording: "My original wording",
  wording_redacted: false,
  status: "pending",
  decision_note_for_owner: null,
  submitted_at: "2026-11-29T08:00:00Z",
  decided_at: null,
  identity_notices: [],
  ...overrides,
});

beforeEach(() => {
  Object.values(api).forEach((m) => m.mockReset());
  refresh.mockReset();
  pathname = "/app/talent/profile/reviews";
});

describe("ReviewsList: content (D-082)", () => {
  it("shows each review with its case reference, exact status label, wording, dates and decision note", () => {
    render(
      <ReviewsList
        unseen={0}
        asOf={AS_OF}
        initial={[
          appeal(),
          appeal({ id: "ap-2", case_reference: "MOD-AAAAAA", status: "upheld", decided_at: "2026-11-30T09:00:00Z", decision_note_for_owner: "Please choose different wording." }),
          appeal({ id: "ap-3", case_reference: "MOD-BBBBBB", status: "exception_granted", entry_type: "language" }),
          appeal({ id: "ap-4", case_reference: "MOD-CCCCCC", status: "withdrawn" }),
          appeal({ id: "ap-5", case_reference: "MOD-DDDDDD", status: "superseded" }),
        ]}
      />,
    );
    const items = within(screen.getByRole("list", { name: "Your reviews" })).getAllByRole("listitem");
    expect(items).toHaveLength(5);
    expect(items.map((i) => within(i).getByRole("heading").textContent)).toEqual([
      "Case MOD-7K3Q9X",
      "Case MOD-AAAAAA",
      "Case MOD-BBBBBB",
      "Case MOD-CCCCCC",
      "Case MOD-DDDDDD",
    ]);
    for (const [i, label] of ["Review requested", "Reviewed — remains hidden", "Approved for visibility", "Withdrawn", "Closed — wording changed"].entries()) {
      expect(within(items[i]).getByText(label)).toBeInTheDocument();
    }
    expect(within(items[0]).getByText("My original wording")).toBeInTheDocument();
    expect(within(items[0]).getByText(formatDate("2026-11-29T08:00:00Z"))).toBeInTheDocument();
    expect(within(items[1]).getByText("Please choose different wording.")).toBeInTheDocument();
    expect(within(items[1]).getByText(formatDate("2026-11-30T09:00:00Z"))).toBeInTheDocument();
    expect(within(items[2]).getByText("Language")).toBeInTheDocument();
  });

  it("shows 'Status unavailable' for any other status and never the raw value", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal({ status: "under_investigation" })]} />);
    expect(screen.getByText("Status unavailable")).toBeInTheDocument();
    expect(screen.queryByText(/under_investigation/)).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Withdraw/ })).not.toBeInTheDocument();
  });

  it("shows the redaction text and never the redacted wording", () => {
    const { container } = render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal({ status: "upheld", wording: null, wording_redacted: true })]} />);
    expect(screen.getByText("Wording redacted from this appeal")).toBeInTheDocument();
    expect(container.textContent).not.toContain("My original wording");
  });

  it("marks removed entries", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal({ status: "withdrawn", entry_removed: true })]} />);
    expect(screen.getByText("Entry removed")).toBeInTheDocument();
  });

  it("shows released identity notices in the approved neutral wording with calendar dates", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal({ identity_notices: [{ accessed_on: "2026-11-29", case_reference: "MOD-7K3Q9X" }] })]} />);
    const notices = screen.getByRole("list", { name: "Identity notices for case MOD-7K3Q9X" });
    expect(notices).toHaveTextContent("An authorised moderator accessed your identity for case MOD-7K3Q9X on 29 Nov 2026.");
  });

  it("never renders internal fields even if they were present in the data", () => {
    const leaky = { ...appeal(), internal_note: "INTERNAL-NOTE", reason: "abusive", decided_by: "moderator-uuid", restriction: { reason: "REASON-TEXT" } } as unknown as OwnerAppeal;
    const { container } = render(<ReviewsList unseen={0} asOf={AS_OF} initial={[leaky]} />);
    for (const secret of ["INTERNAL-NOTE", "abusive", "moderator-uuid", "REASON-TEXT"]) {
      expect(container.textContent).not.toContain(secret);
    }
    expect(container.textContent).not.toMatch(/IAZ/);
  });

  it("shows an empty state", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[]} />);
    expect(screen.getByText("You have not requested any reviews.")).toBeInTheDocument();
    expect(screen.queryByRole("list", { name: "Your reviews" })).not.toBeInTheDocument();
  });
});

describe("ReviewsList: read state (D-079, D-082 item 2)", () => {
  it("marks the displayed list read once, with the exact as_of of its response, then refreshes the counts", async () => {
    api.post.mockResolvedValueOnce({ data: { unseen: 0 } });
    const { rerender } = render(<ReviewsList unseen={2} asOf={AS_OF} initial={[appeal({ status: "upheld" })]} />);
    expect(screen.getByRole("status")).toHaveTextContent("2 new updates since your last visit.");
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1));
    expect(api.post).toHaveBeenCalledWith("/me/moderation/notices/seen", { as_of: AS_OF });
    await waitFor(() => expect(refresh).toHaveBeenCalled());

    rerender(<ReviewsList unseen={2} asOf={AS_OF} initial={[appeal({ status: "upheld" })]} />);
    expect(api.post).toHaveBeenCalledTimes(1);
  });

  it("does not call the read endpoint when nothing is unread", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal()]} />);
    expect(api.post).not.toHaveBeenCalled();
    expect(screen.queryByText(/new update/)).not.toBeInTheDocument();
  });

  it("uses singular wording for one update and leaves updates unread if marking fails", async () => {
    api.post.mockRejectedValueOnce(new ApiError(500, "Server Error"));
    render(<ReviewsList unseen={1} asOf={AS_OF} initial={[appeal({ status: "upheld" })]} />);
    expect(screen.getByText("1 new update since your last visit.")).toBeInTheDocument();
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1));
    expect(refresh).not.toHaveBeenCalled();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });
});

describe("ReviewsList: withdrawal (D-082 item 4)", () => {
  it("offers withdrawal for pending reviews only", () => {
    render(
      <ReviewsList
        unseen={0}
        asOf={AS_OF}
        initial={[appeal(), appeal({ id: "ap-2", case_reference: "MOD-AAAAAA", status: "upheld" }), appeal({ id: "ap-3", case_reference: "MOD-BBBBBB", status: "withdrawn" })]}
      />,
    );
    expect(screen.getAllByRole("button", { name: /^Withdraw review/ }).map((b) => b.getAttribute("aria-label"))).toEqual(["Withdraw review MOD-7K3Q9X"]);
  });

  it("asks for confirmation, withdraws through the owner endpoint and keeps identity notices", async () => {
    const notices = [{ accessed_on: "2026-11-29", case_reference: "MOD-7K3Q9X" }];
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal({ identity_notices: notices })]} />);
    fireEvent.click(screen.getByRole("button", { name: "Withdraw review MOD-7K3Q9X" }));
    const confirm = screen.getByRole("group", { name: "Confirm withdrawing review MOD-7K3Q9X" });
    api.post.mockResolvedValueOnce({ data: { ...appeal(), status: "withdrawn" } });
    fireEvent.click(within(confirm).getByRole("button", { name: "Withdraw" }));

    expect(await screen.findByText("Withdrawn")).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/me/moderation/appeals/ap-1/withdraw");
    expect(screen.getByRole("status")).toHaveTextContent("Review MOD-7K3Q9X withdrawn.");
    expect(screen.queryByRole("button", { name: /Withdraw review/ })).not.toBeInTheDocument();
    expect(screen.getByRole("list", { name: "Identity notices for case MOD-7K3Q9X" })).toBeInTheDocument();
    expect(refresh).toHaveBeenCalled();
  });

  it("can be cancelled", () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal()]} />);
    fireEvent.click(screen.getByRole("button", { name: "Withdraw review MOD-7K3Q9X" }));
    fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
    expect(api.post).not.toHaveBeenCalled();
    expect(screen.getByRole("button", { name: "Withdraw review MOD-7K3Q9X" })).toBeInTheDocument();
  });

  it("shows conflict and not-found errors", async () => {
    render(<ReviewsList unseen={0} asOf={AS_OF} initial={[appeal()]} />);
    api.post.mockRejectedValueOnce(new ApiError(409, "Only a pending review can be withdrawn."));
    fireEvent.click(screen.getByRole("button", { name: "Withdraw review MOD-7K3Q9X" }));
    fireEvent.click(within(screen.getByRole("group")).getByRole("button", { name: "Withdraw" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("Only a pending review can be withdrawn.");

    api.post.mockRejectedValueOnce(new ApiError(404, "Not found."));
    fireEvent.click(screen.getByRole("button", { name: "Withdraw review MOD-7K3Q9X" }));
    fireEvent.click(within(screen.getByRole("group")).getByRole("button", { name: "Withdraw" }));
    await waitFor(() => expect(screen.getByRole("alert")).toHaveTextContent("This review could not be found. Refresh the page and try again."));
    expect(screen.getByText("Review requested")).toBeInTheDocument();
  });
});

describe("ProfileSections: Reviews tab (D-082 item 6)", () => {
  it("adds the Reviews tab, marks it current and shows a small text unread count", () => {
    render(<ProfileSections unseen={2} />);
    const tab = screen.getByRole("link", { name: "Reviews 2 new updates" });
    expect(within(tab).getByText("2 new")).toBeVisible();
    // WCAG 2.5.3: the accessible name contains the visible text, word for word.
    expect(tab).not.toHaveAttribute("aria-label");
    expect(tab.textContent?.replace(/\s+/g, " ")).toBe("Reviews 2 new updates");
    expect(tab).toHaveAttribute("href", "/app/talent/profile/reviews");
    expect(tab).toHaveAttribute("aria-current", "page");
  });

  it("uses singular wording and hides the count when nothing is unread", () => {
    const { unmount } = render(<ProfileSections unseen={1} />);
    expect(screen.getByRole("link", { name: "Reviews 1 new update" })).toBeInTheDocument();
    unmount();

    pathname = "/app/talent/profile/skills";
    render(<ProfileSections />);
    const tab = screen.getByRole("link", { name: "Reviews" });
    expect(tab).not.toHaveAttribute("aria-current");
    expect(screen.getByRole("link", { name: "Skills" })).toHaveAttribute("aria-current", "page");
  });
});
