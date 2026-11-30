import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { IdentityNoticeView, ModerationAppealView, ModerationRestriction, RedactionRequestView } from "@/lib/auth/types";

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
const { RestrictionsManager, ReviewQueue, IdentityNotices, RedactionRequests, OWNER_NOTE_REMINDER } = await import("./moderation-admin");

const restriction = (overrides: Partial<ModerationRestriction> = {}): ModerationRestriction => ({
  id: "r1",
  kind: "skill",
  term: "badword",
  reason: "abusive",
  internal_note: null,
  status: "active",
  restricted_at: "2026-11-29T10:00:00Z",
  lifted_at: null,
  reason_history: [],
  ...overrides,
});

const appeal = (overrides: Partial<ModerationAppealView> = {}): ModerationAppealView => ({
  id: "a1",
  case_reference: "YTP-R-ABC123",
  entry_type: "skill",
  entry_removed: false,
  wording: "badword",
  wording_redacted: false,
  message: "This is my trade name.",
  status: "pending",
  restriction: { id: "r1", kind: "skill", reason: "abusive", status: "active" },
  decision_note_for_owner: null,
  internal_note: null,
  submitted_at: "2026-11-29T10:00:00Z",
  decided_at: null,
  history: [],
  ...overrides,
});

const fill = (label: RegExp, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
});

describe("RestrictionsManager (P7)", () => {
  it("restricts a wording with the API field names", async () => {
    api.post.mockResolvedValue({ data: restriction() });
    render(<RestrictionsManager rows={[]} status="active" />);
    expect(screen.getByText("No active restrictions.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Restrict a wording" }));
    fill(/Applies to/, "skill");
    fill(/Exact wording/, "badword");
    fill(/^Reason/, "abusive");
    fireEvent.click(screen.getByRole("button", { name: "Restrict wording" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/moderation/restrictions", {
        kind: "skill",
        term: "badword",
        reason: "abusive",
        internal_note: null,
        confirm_catalogue_overlap: false,
      }),
    );
    expect(await screen.findByText("Restriction saved.")).toBeInTheDocument();
  });

  it("shows the catalogue-overlap warning and then sends the confirmation", async () => {
    const warning = "This wording is also a catalogue skill or alias. The restriction affects custom entries only; the catalogue entry and its aliases are not affected.";
    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid", { confirm_catalogue_overlap: [warning] })).mockResolvedValueOnce({ data: restriction() });
    render(<RestrictionsManager rows={[]} status="active" />);
    fireEvent.click(screen.getByRole("button", { name: "Restrict a wording" }));
    fill(/Applies to/, "skill");
    fill(/Exact wording/, "Python");
    fill(/^Reason/, "other");
    fireEvent.click(screen.getByRole("button", { name: "Restrict wording" }));
    expect(await screen.findByText(/This wording is also a catalogue skill or alias/)).toBeInTheDocument();

    fill(/Exact wording/, "Python");
    fill(/^Reason/, "other");
    fireEvent.click(screen.getByRole("checkbox", { name: /catalogue entry and its aliases are not affected/ }));
    fireEvent.click(screen.getByRole("button", { name: "Restrict wording" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2));
    expect(api.post.mock.calls[1][1]).toMatchObject({ confirm_catalogue_overlap: true });
  });

  it("corrects a reason (not offering the current one) and lifts with confirmation", async () => {
    api.post.mockResolvedValue({ data: restriction() });
    render(<RestrictionsManager rows={[restriction()]} status="active" />);
    fireEvent.click(screen.getByRole("button", { name: "Correct reason for badword" }));
    const options = within(screen.getByLabelText(/New reason/)).getAllByRole("option").map((o) => o.getAttribute("value"));
    expect(options).not.toContain("abusive");
    fill(/New reason/, "threatening");
    fill(/^Rationale/, "Wrong category chosen.");
    fireEvent.click(screen.getByRole("button", { name: "Save reason" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/restrictions/r1/correct-reason", { reason: "threatening", rationale: "Wrong category chosen." }));

    fireEvent.click(screen.getByRole("button", { name: "Lift restriction on badword" }));
    fireEvent.click(screen.getByRole("button", { name: "Lift restriction" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/restrictions/r1/lift", { confirm: true, internal_note: null }));
  });

  it("shows no actions for lifted restrictions and never shows usage", () => {
    const { container } = render(<RestrictionsManager rows={[restriction({ status: "lifted", lifted_at: "2026-11-30T10:00:00Z" })]} status="lifted" />);
    expect(screen.queryByRole("button")).toBeNull();
    expect(container.textContent).not.toMatch(/\busers?\b.*\buse\b|usage|IAZ/i);
  });
});

describe("ReviewQueue (P7)", () => {
  it("is pseudonymous and shows the case details", () => {
    const { container } = render(<ReviewQueue rows={[appeal()]} />);
    expect(screen.getByText("Case YTP-R-ABC123")).toBeInTheDocument();
    expect(screen.getByText("“badword”")).toBeInTheDocument();
    expect(screen.getByText("This is my trade name.")).toBeInTheDocument();
    expect(container.textContent).not.toMatch(/@|IAZ/);
  });

  it("keeps the restriction with the owner-note reminder", async () => {
    api.post.mockResolvedValue({ data: appeal({ status: "upheld" }) });
    render(<ReviewQueue rows={[appeal()]} />);
    fireEvent.click(screen.getByRole("button", { name: "Keep restriction for case YTP-R-ABC123" }));
    expect(screen.getByText(OWNER_NOTE_REMINDER)).toBeInTheDocument();
    fill(/Note for the user/, "The wording stays hidden.");
    fireEvent.click(screen.getByRole("button", { name: "Keep restriction" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/moderation/appeals/a1/uphold", { decision_note_for_owner: "The wording stays hidden.", internal_note: null }),
    );
    expect(await screen.findByText("Case YTP-R-ABC123: restriction kept.")).toBeInTheDocument();
  });

  it("grants an exception and links a missing-rationale error to its field", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { rationale: ["The rationale field is required."] }));
    render(<ReviewQueue rows={[appeal()]} />);
    fireEvent.click(screen.getByRole("button", { name: "Grant exception for case YTP-R-ABC123" }));
    fireEvent.click(screen.getByRole("button", { name: "Grant exception" }));
    const error = await screen.findByText("The rationale field is required.");
    expect(screen.getByLabelText(/Rationale \(required/)).toHaveAttribute("aria-describedby", expect.stringContaining(error.id));
  });

  it("reveals identity only after a reason and shows it in place", async () => {
    api.post.mockResolvedValue({ data: { identity: { first_name: "Mwila", last_name: "Banda", email: "mwila@example.org" } } });
    render(<ReviewQueue rows={[appeal()]} />);
    expect(screen.queryByText(/Mwila/)).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Reveal identity for case YTP-R-ABC123" }));
    fill(/^Reason \(10 to 500/, "Needed to respond to a legal request.");
    fireEvent.click(screen.getByRole("button", { name: "Reveal identity" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/appeals/a1/reveal-identity", { reason: "Needed to respond to a legal request." }));
    expect(await screen.findByText("Mwila Banda, mwila@example.org")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Reveal identity for case/ })).toBeNull();
  });

  it("sends a delay only when a basis is chosen", async () => {
    api.post.mockResolvedValue({ data: { identity: { first_name: "A", last_name: "B", email: "a@example.org" } } });
    render(<ReviewQueue rows={[appeal()]} />);
    fireEvent.click(screen.getByRole("button", { name: "Reveal identity for case YTP-R-ABC123" }));
    fill(/^Reason \(10 to 500/, "Safety concern reported.");
    fill(/Delay the notice/, "safety");
    fill(/Reason for the delay/, "Active investigation.");
    fireEvent.click(screen.getByRole("button", { name: "Reveal identity" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/moderation/appeals/a1/reveal-identity", {
        reason: "Safety concern reported.",
        delay_notice: { basis: "safety", reason: "Active investigation." },
      }),
    );
  });

  it("offers redaction only for decided, unredacted reviews and shows API conflicts", async () => {
    const { unmount } = render(<ReviewQueue rows={[appeal()]} />);
    expect(screen.queryByRole("button", { name: /Request redaction/ })).toBeNull();
    unmount();

    api.post.mockRejectedValue(new ApiError(409, "A redaction request is already pending for this review."));
    render(<ReviewQueue rows={[appeal({ status: "upheld", decided_at: "2026-11-30T10:00:00Z" })]} />);
    expect(screen.queryByRole("button", { name: /Keep the restriction/ })).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Request redaction for case YTP-R-ABC123" }));
    fill(/^Reason$/, "legal_requirement");
    fill(/Rationale \(10 to 500/, "Court order received for this case.");
    fireEvent.click(screen.getByRole("button", { name: "Send request" }));
    expect(await screen.findByText("A redaction request is already pending for this review.")).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/admin/moderation/appeals/a1/redaction-requests", { redaction_reason: "legal_requirement", request_rationale: "Court order received for this case." });
  });

  it("shows redacted wording without the original", () => {
    render(<ReviewQueue rows={[appeal({ status: "upheld", wording: null, wording_redacted: true })]} />);
    expect(screen.getByText("Wording redacted from this review")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Request redaction/ })).toBeNull();
  });
});

describe("IdentityNotices (P7)", () => {
  const notice = (overrides: Partial<IdentityNoticeView> = {}): IdentityNoticeView => ({
    id: "n1",
    case_reference: "YTP-R-ABC123",
    accessed_at: "2026-11-29T10:00:00Z",
    reason: "Legal request.",
    notice_status: "delayed",
    delay_basis: "legal",
    delay_reason: "Court order.",
    delay_review_due_at: "2026-12-05T10:00:00Z",
    review_due_soon: true,
    release_type: null,
    notified_at: null,
    ...overrides,
  });

  it("renews and releases delayed notices", async () => {
    api.post.mockResolvedValue({ data: notice() });
    render(<IdentityNotices rows={[notice()]} />);
    expect(screen.getByText("Review due soon")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Renew delay for case YTP-R-ABC123" }));
    fill(/^Basis/, "legal");
    fill(/Justification/, "Order still in force.");
    fireEvent.click(screen.getByRole("button", { name: "Renew delay" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/identity-notices/n1/renew", { basis: "legal", justification: "Order still in force." }));

    fireEvent.click(screen.getByRole("button", { name: "Send notice now for case YTP-R-ABC123" }));
    fireEvent.click(screen.getByRole("button", { name: "Send notice" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/identity-notices/n1/release", {}));
  });

  it("has no actions once sent", () => {
    render(<IdentityNotices rows={[notice({ notice_status: "sent", notified_at: "2026-11-30T10:00:00Z", review_due_soon: false })]} />);
    expect(screen.queryByRole("button")).toBeNull();
  });
});

describe("RedactionRequests (P7, two-person control)", () => {
  const req = (overrides: Partial<RedactionRequestView> = {}): RedactionRequestView => ({
    id: "x1",
    case_reference: "YTP-R-ABC123",
    entry_type: "skill",
    appeal_status: "upheld",
    wording_redacted: false,
    redaction_reason: "legal_requirement",
    request_rationale: "Court order received.",
    status: "pending",
    requested_by: { id: "mod-1", name: "Moderator One" },
    requested_at: "2026-11-29T10:00:00Z",
    decided_by: null,
    decided_at: null,
    decision_rationale: null,
    approval_available: true,
    ...overrides,
  });

  it("lets a different approver approve, never the requester", async () => {
    api.post.mockResolvedValue({ data: req({ status: "approved" }) });
    const { unmount } = render(<RedactionRequests rows={[req()]} userId="mod-1" canDecide />);
    expect(screen.queryByRole("button", { name: /Approve redaction/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Cancel request for case YTP-R-ABC123" })).toBeInTheDocument();
    unmount();

    render(<RedactionRequests rows={[req()]} userId="admin-2" canDecide />);
    fireEvent.click(screen.getByRole("button", { name: "Approve redaction for case YTP-R-ABC123" }));
    fill(/Rationale/, "Order verified with legal.");
    fireEvent.click(screen.getByRole("button", { name: "Approve and redact" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/redaction-requests/x1/approve", { rationale: "Order verified with legal." }));
  });

  it("hides decisions from moderators without the approval permission", () => {
    render(<RedactionRequests rows={[req()]} userId="mod-3" canDecide={false} />);
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("explains when approval is not available to this approver", () => {
    render(<RedactionRequests rows={[req({ approval_available: false })]} userId="admin-2" canDecide />);
    expect(screen.getByText("You cannot decide this request.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Approve/ })).toBeNull();
  });

  it("cancels the requester's own pending request", async () => {
    api.post.mockResolvedValue({ data: req({ status: "cancelled" }) });
    render(<RedactionRequests rows={[req()]} userId="mod-1" canDecide={false} />);
    fireEvent.click(screen.getByRole("button", { name: "Cancel request for case YTP-R-ABC123" }));
    fireEvent.click(screen.getByRole("button", { name: "Cancel request" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/moderation/redaction-requests/x1/cancel", {}));
  });
});

describe("accessible names include the visible text (WCAG 2.5.3)", () => {
  it("holds for every moderator action button", () => {
    const { container } = render(
      <>
        <RestrictionsManager rows={[restriction()]} status="active" />
        <ReviewQueue rows={[appeal(), appeal({ id: "a2", case_reference: "YTP-R-DEF456", status: "upheld", decided_at: "2026-11-30T10:00:00Z" })]} />
        <IdentityNotices
          rows={[{ id: "n1", case_reference: "YTP-R-ABC123", accessed_at: null, reason: "Legal.", notice_status: "delayed", delay_basis: "legal", delay_reason: null, delay_review_due_at: null, review_due_soon: false, release_type: null, notified_at: null }]}
        />
        <RedactionRequests
          rows={[{ id: "x1", case_reference: "YTP-R-ABC123", entry_type: "skill", appeal_status: "upheld", wording_redacted: false, redaction_reason: "legal_requirement", request_rationale: "Order.", status: "pending", requested_by: { id: "mod-1", name: "Moderator" }, requested_at: null, decided_by: null, decided_at: null, decision_rationale: null, approval_available: true }]}
          userId="mod-1"
          canDecide
        />
      </>,
    );
    const buttons = Array.from(container.querySelectorAll("button"));
    expect(buttons.length).toBeGreaterThan(8);
    for (const b of buttons) {
      const name = b.getAttribute("aria-label");
      if (name) expect(name.toLowerCase(), name).toContain((b.textContent ?? "").trim().toLowerCase());
    }
  });
});
