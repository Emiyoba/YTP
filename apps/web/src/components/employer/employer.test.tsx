import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { MembersResponse, Organisation } from "@/lib/auth/types";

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
const { OrganisationForm } = await import("./organisation-form");
const { MembersManager } = await import("./members-manager");
const { InvitationsPanel } = await import("./invitations-panel");
const { DeleteOrganisation, OrganisationLogo } = await import("./organisation-logo");

const provinces = [{ id: "p1", slug: "copperbelt", name: "Copperbelt" }];
const organisation = (over: Partial<Organisation> = {}): Organisation => ({
  id: "o1",
  name: "Copperbelt Solar Ltd",
  type: "company",
  description: null,
  industry: null,
  province: null,
  town: null,
  website: null,
  contact_email: "hiring@solar.example",
  contact_phone: null,
  logo: null,
  verification: { status: "unverified", verified_at: null, expires_at: null },
  my_role: "owner",
  created_at: "2026-12-03T08:00:00Z",
  ...over,
});
const members = (over: Partial<MembersResponse> = {}): MembersResponse => ({
  data: [
    { id: "m1", name: "Enock Miyoba", email: "enock@solar.example", role: "owner", joined_at: "2026-12-01T08:00:00Z", is_me: true },
    { id: "m2", name: "Chanda Mwila", email: "chanda@solar.example", role: "recruiter", joined_at: "2026-12-02T08:00:00Z", is_me: false },
  ],
  invitations: [],
  limit: 25,
  ...over,
});

beforeEach(() => {
  Object.values(api).forEach((fn) => fn.mockReset());
  uploadFile.mockReset();
});

describe("OrganisationForm (M3.1)", () => {
  it("creates an organisation, sends empty optional fields as null and opens it", async () => {
    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid", { name: ["The name field is required."], type: ["The selected type is invalid."] }));
    api.post.mockResolvedValueOnce({ data: organisation() });
    render(<OrganisationForm industries={[]} provinces={provinces} defaultEmail="me@solar.example" />);
    expect(screen.getByLabelText("Contact email")).toHaveValue("me@solar.example");

    fireEvent.click(screen.getByRole("button", { name: "Create organisation" }));
    expect(await screen.findByText("The name field is required.")).toBeInTheDocument();
    expect(screen.getByLabelText("Type of organisation")).toHaveAttribute("aria-invalid", "true");

    fireEvent.change(screen.getByLabelText("Organisation name"), { target: { value: "Copperbelt Solar Ltd" } });
    fireEvent.change(screen.getByLabelText("Type of organisation"), { target: { value: "company" } });
    fireEvent.change(screen.getByLabelText("Province (optional)"), { target: { value: "p1" } });
    fireEvent.click(screen.getByRole("button", { name: "Create organisation" }));
    await waitFor(() => expect(navigation.router.push).toHaveBeenCalledWith("/app/employer/organisations/o1/profile"));
    expect(api.post).toHaveBeenLastCalledWith("/employer/organisations", expect.objectContaining({ name: "Copperbelt Solar Ltd", type: "company", province_id: "p1", website: null, town: null }));
  });

  it("lets an owner save changes", async () => {
    api.patch.mockResolvedValueOnce({ data: organisation({ town: "Kitwe" }) });
    render(<OrganisationForm organisation={organisation()} industries={[]} provinces={provinces} />);
    fireEvent.change(screen.getByLabelText("Town or city (optional)"), { target: { value: "Kitwe" } });
    fireEvent.click(screen.getByRole("button", { name: "Save details" }));
    expect(await screen.findByText("Organisation details saved.")).toBeInTheDocument();
    expect(api.patch).toHaveBeenCalledWith("/employer/organisations/o1", expect.objectContaining({ town: "Kitwe" }));
  });
});

describe("MembersManager (M3.1)", () => {
  it("invites a member and shows the open invitation", async () => {
    api.post.mockResolvedValueOnce({ data: { id: "i1", email: "new@solar.example", role: "owner", invited_by: "Enock Miyoba", expires_at: "2026-12-17T08:00:00Z" } });
    render(<MembersManager organisationId="o1" isOwner initial={members()} />);
    fireEvent.change(screen.getByLabelText("Email address"), { target: { value: "New@Solar.example" } });
    fireEvent.click(screen.getByRole("radio", { name: /Owner/ }));
    fireEvent.click(screen.getByRole("button", { name: "Send invitation" }));
    expect(await screen.findByText("Invitation sent to new@solar.example.")).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/employer/organisations/o1/invitations", { email: "New@Solar.example", role: "owner" });
    expect(within(screen.getByRole("list", { name: "Open invitations" })).getByText("new@solar.example")).toBeInTheDocument();
  });

  it("explains the last-owner rule and lets a member leave", async () => {
    api.patch.mockRejectedValueOnce(new ApiError(422, "Invalid", { member: ["An organisation must keep at least one owner. Make someone else an owner first."] }));
    api.delete.mockResolvedValueOnce(null);
    render(<MembersManager organisationId="o1" isOwner initial={members()} />);
    fireEvent.change(screen.getByLabelText("Role of Enock Miyoba"), { target: { value: "recruiter" } });
    expect(await screen.findByText("An organisation must keep at least one owner. Make someone else an owner first.")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Leave the organisation" }));
    await waitFor(() => expect(navigation.router.push).toHaveBeenCalledWith("/app/employer"));
    expect(api.delete).toHaveBeenCalledWith("/employer/organisations/o1/members/m1");
  });

  it("shows recruiters the members without owner controls", () => {
    render(<MembersManager organisationId="o1" isOwner={false} initial={members()} />);
    expect(screen.queryByRole("form", { name: "Invite a member" })).toBeNull();
    expect(screen.queryByLabelText("Role of Chanda Mwila")).toBeNull();
    expect(screen.queryByRole("button", { name: "Remove Chanda Mwila" })).toBeNull();
    expect(screen.getByRole("button", { name: "Leave the organisation" })).toBeInTheDocument();
  });
});

describe("InvitationsPanel (M3.1)", () => {
  const invitation = { id: "i1", organisation: { id: "o1", name: "Copperbelt Solar Ltd" }, role: "recruiter" as const, invited_by: "Enock Miyoba", expires_at: "2026-12-17T08:00:00Z" };

  it("accepts an invitation", async () => {
    api.post.mockResolvedValueOnce({ data: { organisation_id: "o1", role: "recruiter" } });
    render(<InvitationsPanel initial={[invitation]} canAccept />);
    fireEvent.click(screen.getByRole("button", { name: "Accept invitation to Copperbelt Solar Ltd" }));
    expect(await screen.findByText("You joined Copperbelt Solar Ltd.")).toBeInTheDocument();
    expect(api.post).toHaveBeenCalledWith("/me/organisation-invitations/i1/accept");
  });

  it("explains that the Employer role is needed, and still allows declining", async () => {
    api.post.mockResolvedValueOnce(null);
    render(<InvitationsPanel initial={[invitation]} canAccept={false} settingsHref="/app/talent/settings" />);
    expect(screen.getByRole("link", { name: "Apply for it in your account settings" })).toHaveAttribute("href", "/app/talent/settings");
    expect(screen.getByRole("button", { name: "Accept invitation to Copperbelt Solar Ltd" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Decline invitation to Copperbelt Solar Ltd" }));
    expect(await screen.findByText("Invitation declined.")).toBeInTheDocument();
  });

  it("renders nothing without invitations", () => {
    const { container } = render(<InvitationsPanel initial={[]} canAccept />);
    expect(container).toBeEmptyDOMElement();
  });
});

describe("Logo and deletion (M3.1)", () => {
  it("refuses a non-image before uploading and shows the checking state", async () => {
    uploadFile.mockResolvedValueOnce({});
    const { rerender } = render(<OrganisationLogo organisation={organisation()} canEdit />);
    fireEvent.change(screen.getByLabelText("Choose a logo image"), { target: { files: [new File(["%PDF"], "logo.pdf", { type: "application/pdf" })] } });
    expect(await screen.findByText("Choose a PNG or JPG image of 2 MB or less.")).toBeInTheDocument();
    expect(uploadFile).not.toHaveBeenCalled();

    fireEvent.change(screen.getByLabelText("Choose a logo image"), { target: { files: [new File(["png"], "logo.png", { type: "image/png" })] } });
    await waitFor(() => expect(uploadFile).toHaveBeenCalledWith("/employer/organisations/o1/logo", expect.any(File)));
    rerender(<OrganisationLogo organisation={organisation({ logo: { status: "checking", url: null } })} canEdit />);
    expect(screen.getByText(/It appears here automatically in a few seconds/)).toBeInTheDocument();
  });

  it("deletes the organisation only after its name is typed", async () => {
    api.delete.mockResolvedValueOnce(null);
    render(<DeleteOrganisation organisation={organisation()} />);
    fireEvent.click(screen.getByRole("button", { name: "Delete organisation…" }));
    expect(screen.getByRole("button", { name: "Delete permanently" })).toBeDisabled();
    fireEvent.change(screen.getByLabelText("Type “Copperbelt Solar Ltd” to confirm"), { target: { value: "Copperbelt Solar Ltd" } });
    fireEvent.click(screen.getByRole("button", { name: "Delete permanently" }));
    await waitFor(() => expect(navigation.router.push).toHaveBeenCalledWith("/app/employer"));
    expect(api.delete).toHaveBeenCalledWith("/employer/organisations/o1", { confirm_name: "Copperbelt Solar Ltd" });
  });
});
