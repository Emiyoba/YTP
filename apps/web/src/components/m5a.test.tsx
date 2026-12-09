import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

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
const { AskForMoreForm, WithdrawRequestButton } = await import("./entitlements/ask-for-more");
const { AgreementForm, GrantRequestForm, AddOrganisationsForm } = await import("./entitlements/staff-forms");
const { allowanceReason, lastDay, valueText } = await import("@/lib/entitlements");

const ORG = "01a2575c-af13-7eb4-95a8-94b6fbef77f1";
const catalogue = [
  {
    code: "employer.invitations",
    name: "Invitations to apply",
    description: "How many young people an organisation may invite to apply in any 24 hours.",
    kind: "limit" as const,
    subject: "organisation" as const,
    free_value: 20,
    period: "rolling_24h" as const,
    max_value: 1000,
    unit: "invitations",
  },
];
const base = { feature: "employer.invitations", name: "Invitations to apply", free_value: 20, period: "rolling_24h" as const, unit: "invitations", suspended: false, grant: null, ended_recently: null };

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
});

describe("allowance wording (M5a)", () => {
  it("words values, last days and reasons the same way everywhere", () => {
    expect(valueText(50, "invitations", "rolling_24h")).toBe("50 invitations in any 24 hours");
    expect(valueText(1, null, null)).toBe("On");
    expect(lastDay("2027-06-08T22:00:00Z")).toBe("8 June 2027");
    expect(allowanceReason({ ...base, value: 20 })).toBe("The free limit for every organisation.");
    expect(allowanceReason({ ...base, value: 20, suspended: true })).toBe("Your organisation is suspended, so only the free limit applies.");
    expect(
      allowanceReason({
        ...base,
        value: 60,
        grant: { id: "g", source: "sponsored", value: 60, starts_at: "2027-01-01T00:00:00Z", ends_at: "2027-06-08T22:00:00Z", agreement: { reference: "IAZ-1", partner_name: "IAZ" } },
      }),
    ).toBe("Raised from the free 20 through the partner programme of IAZ, until 8 June 2027.");
    expect(allowanceReason({ ...base, value: 20, ended_recently: { ended_at: "2027-03-10T22:00:00Z", value: 60, source: "complimentary", revoked: false } })).toBe(
      "The free limit. A higher limit ended on 10 March 2027.",
    );
  });
});

describe("AskForMoreForm (M5a §1.1)", () => {
  it("checks the reason and number, then sends the request", async () => {
    api.post.mockResolvedValue({ data: { id: "r1" } });
    render(<AskForMoreForm organisationId={ORG} feature="employer.invitations" name="Invitations to apply" unit="invitations" current={20} max={1000} />);
    const form = screen.getByRole("form", { name: "Ask YTP for more invitations" });
    fireEvent.click(within(form).getByRole("button", { name: "Send the request" }));
    expect(await screen.findByText(/at least 10 characters/)).toBeInTheDocument();

    fireEvent.change(within(form).getByRole("textbox", { name: "Why does your organisation need more?" }), { target: { value: "Recruiting 40 interns for the mining season." } });
    fireEvent.change(within(form).getByRole("textbox", { name: "How many invitations would you need? (optional)" }), { target: { value: "10" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the request" }));
    expect(await screen.findByText("Enter a whole number above 20 and at most 1000, or leave it empty.")).toBeInTheDocument();
    expect(api.post).not.toHaveBeenCalled();

    fireEvent.change(within(form).getByRole("textbox", { name: "How many invitations would you need? (optional)" }), { target: { value: "40" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the request" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith(`/employer/organisations/${ORG}/allowances/requests`, {
        feature: "employer.invitations",
        reason: "Recruiting 40 interns for the mining season.",
        value: 40,
      }),
    );
    expect(await screen.findByText(/Request sent\. YTP will tell you/)).toBeInTheDocument();
  });

  it("shows the API's refusal", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Your organisation can ask at most 3 times in 30 days for this.", {}));
    render(<AskForMoreForm organisationId={ORG} feature="employer.invitations" name="Invitations to apply" unit="invitations" current={20} max={1000} />);
    fireEvent.change(screen.getByRole("textbox", { name: "Why does your organisation need more?" }), { target: { value: "Recruiting 40 interns for the season." } });
    fireEvent.click(screen.getByRole("button", { name: "Send the request" }));
    expect(await screen.findByText("Your organisation can ask at most 3 times in 30 days for this.")).toBeInTheDocument();
  });

  it("lets the person who asked withdraw", async () => {
    api.post.mockResolvedValue({});
    render(<WithdrawRequestButton organisationId={ORG} requestId="r1" />);
    fireEvent.click(screen.getByRole("button", { name: "Withdraw my request" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith(`/employer/organisations/${ORG}/allowances/requests/r1/withdraw`));
  });
});

describe("staff forms (M5a §1.2, §1.4)", () => {
  it("requests a grant answering an organisation's request, within the feature's limits", async () => {
    api.post.mockResolvedValue({ data: { id: "g1" } });
    render(
      <GrantRequestForm
        catalogue={catalogue}
        answering={{ requestId: "r1", organisation: { id: ORG, name: "Copperbelt Solar Ltd", verification_status: "verified", suspended: false, invitations: 20 }, feature: "employer.invitations", value: 40 }}
      />,
    );
    const form = screen.getByRole("form", { name: "Grant the request from Copperbelt Solar Ltd" });
    fireEvent.change(within(form).getByRole("textbox", { name: "New limit (invitations)" }), { target: { value: "20" } });
    fireEvent.click(within(form).getByRole("button", { name: "Request the grant" }));
    expect(await screen.findByText("Enter a whole number above 20 and at most 1000.")).toBeInTheDocument();

    fireEvent.change(within(form).getByRole("textbox", { name: "New limit (invitations)" }), { target: { value: "40" } });
    fireEvent.change(within(form).getByRole("textbox", { name: "Reason" }), { target: { value: "Season recruitment agreed by phone." } });
    fireEvent.click(within(form).getByRole("button", { name: "Request the grant" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/entitlements/grants", expect.objectContaining({ organisation_id: ORG, value: 40, request_id: "r1", source: "complimentary" })));
    expect(await screen.findByText(/Another finance staff member must approve it/)).toBeInTheDocument();
  });

  it("needs a term for an agreement and sends only the features given", async () => {
    api.post.mockResolvedValue({ data: { id: "a1" } });
    render(<AgreementForm catalogue={catalogue} />);
    const form = screen.getByRole("form", { name: "Request a partner agreement" });
    fireEvent.change(within(form).getByRole("textbox", { name: "Reference" }), { target: { value: "IAZ-2027-01" } });
    fireEvent.change(within(form).getByRole("textbox", { name: "Partner" }), { target: { value: "Interns Association of Zambia" } });
    fireEvent.change(within(form).getByRole("textbox", { name: "What was agreed" }), { target: { value: "Sponsored invitations for the 2027 drive." } });
    fireEvent.click(within(form).getByRole("button", { name: "Request approval" }));
    expect(await screen.findByText("Give a value for at least one feature.")).toBeInTheDocument();
    fireEvent.change(within(form).getByRole("textbox", { name: /Invitations to apply \(free: 20/ }), { target: { value: "60" } });
    fireEvent.click(within(form).getByRole("button", { name: "Request approval" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith(
        "/admin/entitlements/agreements",
        expect.objectContaining({ reference: "IAZ-2027-01", max_organisations: 10, terms: [{ feature: "employer.invitations", value: 60 }] }),
      ),
    );
  });

  it("finds organisations to add to an agreement", async () => {
    api.get.mockResolvedValue({ data: [{ id: ORG, name: "Copperbelt Solar Ltd", verification_status: "verified", suspended: false, invitations: 20 }] });
    api.post.mockResolvedValue({ data: { added: 1 } });
    render(<AddOrganisationsForm agreementId="a1" />);
    const form = screen.getByRole("form", { name: "Add organisations to this agreement" });
    fireEvent.click(within(form).getByRole("button", { name: "Add" }));
    expect(await screen.findByText("Choose at least one organisation.")).toBeInTheDocument();
    fireEvent.change(within(form).getByRole("textbox", { name: "Search by name" }), { target: { value: "copper" } });
    fireEvent.click(within(form).getByRole("button", { name: "Search" }));
    fireEvent.click(await within(form).findByRole("checkbox", { name: /Copperbelt Solar Ltd/ }));
    fireEvent.change(within(form).getByRole("textbox", { name: "Reason" }), { target: { value: "Member of the 2027 internship drive." } });
    fireEvent.click(within(form).getByRole("button", { name: "Add" }));
    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/entitlements/agreements/a1/organisations", { organisation_ids: [ORG], reason: "Member of the 2027 internship drive.", request_id: null }),
    );
    expect(api.get).toHaveBeenCalledWith("/admin/entitlements/organisations?q=copper");
    expect(await screen.findByText(/Added\. 1 grant made/)).toBeInTheDocument();
  });
});
