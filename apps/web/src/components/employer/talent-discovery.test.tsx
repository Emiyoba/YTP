import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { MyTalentInvitation, TalentProfileOpened } from "@/lib/auth/types";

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
const { TalentProfilePanel } = await import("./talent-profile");
const { TalentInvitations } = await import("@/components/talent/talent-invitations");
const { ProfileViews } = await import("@/components/talent/profile-views");

beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

const opened = (over: Partial<TalentProfileOpened> = {}): TalentProfileOpened => ({
  profile: {
    id: "tp1",
    name: "Mwila Banda",
    self_declared: true,
    category: "graduate",
    headline: "Junior data analyst",
    bio: "Statistics graduate.",
    province: "Lusaka",
    town: "Lusaka",
    availability: "immediately",
    availability_note: null,
    open_to: ["jobs"],
    career_interests: ["Data analyst"],
    industries: ["Health"],
  },
  sections: { skills: [{ id: "s1", name: "Microsoft Excel", level: "Advanced" }] },
  invitations: [],
  postings: [
    { id: "p1", title: "Data clerk", type: "job" },
    { id: "p2", title: "M&E intern", type: "internship" },
  ],
  invitations_left_today: 20,
  ...over,
});

const ORG = "11111111-1111-1111-1111-111111111111";
const PROFILE = "22222222-2222-2222-2222-222222222222";
const BASE = `/employer/organisations/${ORG}/talent/${PROFILE}`;

describe("TalentProfilePanel (M3.7)", () => {
  it("opens the profile once, labels it self-declared and shows no contact details", async () => {
    api.post.mockResolvedValue({ data: opened() });
    render(<TalentProfilePanel organisationId={ORG} profileId={PROFILE} />);
    expect(await screen.findByText("Mwila Banda")).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledTimes(1);
    expect(api.post).toHaveBeenCalledWith(`${BASE}/open`);
    expect(screen.getByText("Self-declared. Employers make their own assessment.")).toBeInTheDocument();
    expect(screen.getByText(/Microsoft Excel/)).toBeInTheDocument();
    expect(screen.getByText("Data analyst")).toBeInTheDocument();
    expect(screen.queryByText(/@/)).not.toBeInTheDocument();
  });

  it("explains when the profile is no longer available", async () => {
    api.post.mockRejectedValue(new ApiError(404, "Not found"));
    render(<TalentProfilePanel organisationId={ORG} profileId={PROFILE} />);
    expect(await screen.findByText(/The person may have made it private/)).toBeInTheDocument();
  });

  it("invites to an open posting not yet used, then lists the invitation", async () => {
    api.post.mockResolvedValueOnce({ data: opened({ invitations: [{ id: "i0", posting_id: "p1", posting_title: "Data clerk", status: "declined", created_at: "2026-12-03T08:00:00Z" }] }) });
    render(<TalentProfilePanel organisationId={ORG} profileId={PROFILE} />);
    const form = await screen.findByRole("form", { name: "Invitation for Mwila Banda" });
    const select = within(form).getByRole("combobox", { name: "Opportunity" });
    expect(within(select).getAllByRole("option").map((o) => o.textContent)).toEqual(["M&E intern"]);

    api.post.mockResolvedValueOnce({ data: { message: "Invitation sent.", invitations_left_today: 19 } });
    fireEvent.change(within(form).getByRole("textbox", { name: "Message (optional)" }), { target: { value: "We liked your profile." } });
    fireEvent.click(within(form).getByRole("button", { name: "Send invitation" }));
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith(`${BASE}/invitations`, { posting_id: "p2", message: "We liked your profile." }));
    expect(await screen.findByText("Invitation sent.")).toBeInTheDocument();
    expect(within(screen.getByRole("list", { name: "Invitations sent to this person" })).getAllByRole("listitem")).toHaveLength(2);
    expect(screen.getByText(/You have invited this person to all your open opportunities/)).toBeInTheDocument();
  });

  it("stops offering invitations at the limit and offers to ask YTP for more (M5a)", async () => {
    const allowance = {
      feature: "employer.invitations",
      name: "Invitations to apply",
      value: 20,
      free_value: 20,
      period: "rolling_24h" as const,
      unit: "invitations",
      suspended: false,
      grant: null,
      ended_recently: null,
      left: 0,
      allowances_path: `/app/employer/organisations/${ORG}/allowances`,
    };
    api.post.mockResolvedValue({ data: opened({ invitations_left_today: 0, invitation_allowance: allowance }) });
    const { unmount } = render(<TalentProfilePanel organisationId={ORG} profileId={PROFILE} />);
    expect(await screen.findByText("Your organisation has sent 20 invitations in the last 24 hours. Try again later.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Send invitation" })).not.toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Ask YTP for a higher limit" })).toHaveAttribute("href", `/app/employer/organisations/${ORG}/allowances`);
    unmount();

    // A higher limit that ended is named, with its last day (Lusaka).
    api.post.mockResolvedValue({
      data: opened({ invitations_left_today: 0, invitation_allowance: { ...allowance, ended_recently: { ended_at: "2027-03-10T22:00:00Z", value: 60, source: "sponsored", revoked: false } } }),
    });
    render(<TalentProfilePanel organisationId={ORG} profileId={PROFILE} />);
    expect(await screen.findByText(/Your higher limit ended on 10 March 2027\. Your organisation is back to 20 invitations in any 24 hours/)).toBeInTheDocument();
  });
});

const invitation = (over: Partial<MyTalentInvitation> = {}): MyTalentInvitation => ({
  id: "i1",
  status: "sent",
  message: "We liked your profile.",
  created_at: "2026-12-04T08:00:00Z",
  responded_at: null,
  organisation: { id: ORG, name: "Copperbelt Solar Ltd" },
  posting: { id: "p1", title: "Solar technician", type: "job", closes_at: "2027-01-01T00:00:00Z", accepting_applications: true },
  ...over,
});

describe("TalentInvitations (M3.7)", () => {
  it("shows the invitation, links to the opportunity and declines", async () => {
    api.post.mockResolvedValue({});
    render(<TalentInvitations initial={[invitation()]} />);
    expect(screen.getByText("Solar technician")).toBeInTheDocument();
    expect(screen.getByText(/Copperbelt Solar Ltd/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "View the opportunity" })).toHaveAttribute("href", "/opportunities/p1");
    fireEvent.click(screen.getByRole("button", { name: "Decline" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/talent-invitations/i1/decline"));
    expect(await screen.findByText("Declined")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Decline" })).not.toBeInTheDocument();
  });

  it("reports an invitation through its own endpoint", async () => {
    api.post.mockResolvedValue({ data: { message: "Thank you." } });
    render(<TalentInvitations initial={[invitation()]} />);
    fireEvent.click(screen.getByRole("button", { name: "Report this invitation" }));
    const form = screen.getByRole("form", { name: "Report this invitation" });
    fireEvent.change(within(form).getByRole("combobox", { name: "What is wrong?" }), { target: { value: "asks_for_money" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send report" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/talent-invitations/i1/report", { reason: "asks_for_money", details: null }));
  });

  it("says when the opportunity no longer takes applications, and when there are none", () => {
    const { unmount } = render(<TalentInvitations initial={[invitation({ status: "applied", posting: { ...invitation().posting!, accepting_applications: false } })]} />);
    expect(screen.getByText("No longer accepting applications")).toBeInTheDocument();
    expect(screen.getByText("Applied")).toBeInTheDocument();
    unmount();
    render(<TalentInvitations initial={[]} />);
    expect(screen.getByText(/No invitations/)).toBeInTheDocument();
  });
});

describe("ProfileViews (M3.7)", () => {
  it("lists organisations and dates only", () => {
    render(<ProfileViews entries={[{ id: "v1", organisation: "Copperbelt Solar Ltd", viewed_at: "2026-12-04T08:00:00Z" }]} total={1} />);
    expect(within(screen.getByRole("list", { name: "Profile views" })).getByText("Copperbelt Solar Ltd viewed your profile")).toBeInTheDocument();
  });
});
