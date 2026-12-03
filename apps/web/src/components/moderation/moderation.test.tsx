import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ModerationAction, ModerationAppeal, ModerationTarget } from "@/lib/auth/types";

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
const { ReportForm } = await import("./report-form");
const { ModerationTargetPanel } = await import("./moderation-target");
const { AppealsList } = await import("./appeals-list");
const { ModerationNotices } = await import("./moderation-notices");

beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

const action = (over: Partial<ModerationAction> = {}): ModerationAction => ({
  id: "a1",
  action: "hide_posting",
  label: "Posting hidden",
  reason: "The pay shown is not what the job pays.",
  posting: { id: "p1", title: "Solar technician" },
  at: "2026-12-03T08:00:00Z",
  reversed: false,
  appeal: null,
  moderator: null,
  ...over,
});

describe("ReportForm (M3.6)", () => {
  it("opens on request and sends the reason and details for a posting", async () => {
    api.post.mockResolvedValue({ data: { message: "Thank you. The YTP team will look at your report." } });
    render(<ReportForm postingId="p1" what="this opportunity" />);
    fireEvent.click(screen.getByRole("button", { name: "Report this opportunity" }));
    const form = screen.getByRole("form", { name: "Report this opportunity" });
    fireEvent.change(within(form).getByLabelText("What is wrong?"), { target: { value: "asks_for_money" } });
    fireEvent.change(within(form).getByLabelText(/Details/), { target: { value: "They asked for K500." } });
    fireEvent.submit(form);
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/opportunity-reports", { posting_id: "p1", organisation_id: null, reason: "asks_for_money", details: "They asked for K500." }),
    );
    expect(await screen.findByText(/The YTP team will look at your report/)).toBeInTheDocument();
  });

  it("shows the API's reason, for example a repeat report", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { report: ["You have already reported this. The YTP team will look at it."] }));
    render(<ReportForm organisationId="o1" what="this organisation" />);
    fireEvent.click(screen.getByRole("button", { name: "Report this organisation" }));
    fireEvent.submit(screen.getByRole("form", { name: "Report this organisation" }));
    expect(await screen.findByText(/already reported this/)).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/opportunity-reports", expect.objectContaining({ organisation_id: "o1", posting_id: null }));
  });
});

const target = (over: Partial<ModerationTarget> = {}): ModerationTarget => ({
  organisation: { id: "o1", name: "Copperbelt Solar Ltd", verified: true, suspended: false, suspended_at: null },
  posting: {
    id: "p1",
    title: "Solar technician",
    type: "job",
    status: "published",
    moderation_status: "visible",
    description: "Pay a registration fee of K500.",
    responsibilities: null,
    requirements: null,
    is_paid: null,
    pay_min: null,
    pay_max: null,
    pay_period: null,
  },
  reports: [{ id: "r1", reason: "asks_for_money", reason_label: "Asks applicants for money", details: 'Wording found: "registration fee"', automatic: true, status: "open", at: "2026-12-03T08:00:00Z" }],
  actions: [],
  available: ["hide_posting", "remove_posting", "suspend_organisation"],
  ...over,
});

describe("ModerationTargetPanel (M3.6)", () => {
  it("records an action with a reason, and dismisses open reports", async () => {
    api.post.mockResolvedValue({});
    render(<ModerationTargetPanel target={target()} />);
    expect(screen.getByText("Automatic flag")).toBeInTheDocument();
    const form = screen.getByRole("form", { name: "Take an action" });
    fireEvent.click(within(form).getByLabelText(/Remove the posting/));
    fireEvent.change(within(form).getByLabelText(/Reason/), { target: { value: "Asks applicants to pay a fee." } });
    fireEvent.submit(form);
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/opportunity-moderation/actions", {
        organisation_id: "o1",
        posting_id: "p1",
        action: "remove_posting",
        reason: "Asks applicants to pay a fee.",
      }),
    );
    fireEvent.click(screen.getByRole("button", { name: "Dismiss the open reports" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/opportunity-moderation/dismiss", { organisation_id: "o1", posting_id: "p1" }));
  });
});

const appeal = (over: Partial<ModerationAppeal> = {}): ModerationAppeal => ({
  id: "ap1",
  organisation: { id: "o1", name: "Copperbelt Solar Ltd" },
  action: action({ moderator: "first@ytp.example" }),
  message: "We corrected the pay.",
  status: "pending",
  mine: false,
  decided_by: null,
  decision_reason: null,
  at: "2026-12-03T09:00:00Z",
  ...over,
});

describe("AppealsList (M3.6)", () => {
  it("another moderator overturns or upholds with a reason", async () => {
    api.post.mockResolvedValue({});
    render(<AppealsList appeals={[appeal()]} />);
    const form = screen.getByRole("form", { name: "Decide the review for Copperbelt Solar Ltd" });
    fireEvent.change(within(form).getByRole("textbox"), { target: { value: "The pay is now correct." } });
    fireEvent.click(within(form).getByRole("button", { name: /Overturn/ }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/opportunity-moderation/appeals/ap1/decide", { decision: "overturned", reason: "The pay is now correct." }));
  });

  it("the moderator who acted cannot decide", () => {
    render(<AppealsList appeals={[appeal({ mine: true })]} />);
    expect(screen.queryByRole("form")).not.toBeInTheDocument();
    expect(screen.getByText(/another moderator must decide/)).toBeInTheDocument();
  });
});

describe("ModerationNotices (M3.6)", () => {
  it("shows the action and reason as YTP, and lets an owner ask for a review once", async () => {
    api.post.mockResolvedValue({});
    render(<ModerationNotices organisationId="o1" notices={[action({ can_appeal: true }), action({ id: "a2", appeal: { status: "pending", decision_reason: null } })]} />);
    expect(screen.getAllByText("The pay shown is not what the job pays.")).toHaveLength(2);
    expect(screen.getByText("Review: waiting for a decision")).toBeInTheDocument();
    const form = screen.getByRole("form", { name: "Ask for a review of: Posting hidden" });
    fireEvent.change(within(form).getByRole("textbox"), { target: { value: "We fixed the pay." } });
    fireEvent.submit(form);
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/moderation/a1/appeal", { message: "We fixed the pay." }));
    expect(screen.getAllByRole("form")).toHaveLength(1);
  });

  it("says when there are no notices", () => {
    render(<ModerationNotices organisationId="o1" notices={[]} />);
    expect(screen.getByText(/no moderation action/)).toBeInTheDocument();
  });
});
