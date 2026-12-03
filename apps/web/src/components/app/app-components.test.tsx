import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { AdminRole, AdminUser } from "@/lib/auth/types";
import { navigation } from "../../../vitest.setup";

const put = vi.fn();
const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a), post: (...a: unknown[]) => post(...a), patch: vi.fn(), get: vi.fn() },
}));

const goTo = vi.fn();
vi.mock("@/lib/navigation", () => ({ goTo: (...a: unknown[]) => goTo(...a) }));

const { ApiError } = await import("@/lib/api-client");
const { WorkspaceSwitcher } = await import("./workspace-switcher");
const { AdminUserActions } = await import("./admin-user-actions");
const { AccessDenied, PlannedFeatures } = await import("./workspace-shell");

function rejectWith(error: unknown) {
  post.mockImplementation(() => Promise.reject(error));
}

describe("WorkspaceSwitcher", () => {
  beforeEach(() => {
    put.mockReset().mockResolvedValue({});
  });

  it("lists only the workspaces the API granted, with the current one selected", () => {
    navigation.pathname = "/app/mentor";
    render(
      <WorkspaceSwitcher
        workspaces={[
          { slug: "talent", name: "Talent" },
          { slug: "mentor", name: "Mentor" },
        ]}
      />,
    );
    const select = screen.getByRole("combobox", { name: "Switch workspace" }) as HTMLSelectElement;
    expect([...select.options].map((o) => o.value)).toEqual(["talent", "mentor"]);
    expect(select.value).toBe("mentor");
  });

  it("remembers the choice server-side, then navigates", async () => {
    navigation.pathname = "/app/talent";
    render(
      <WorkspaceSwitcher
        workspaces={[
          { slug: "talent", name: "Talent" },
          { slug: "client", name: "Client" },
        ]}
      />,
    );
    fireEvent.change(screen.getByRole("combobox"), { target: { value: "client" } });

    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/app/client"));
    expect(put).toHaveBeenCalledWith("/me/workspace", { workspace: "client" });
  });

  it("shows a plain label when there is only one workspace", () => {
    render(<WorkspaceSwitcher workspaces={[{ slug: "talent", name: "Talent" }]} />);
    expect(screen.queryByRole("combobox")).not.toBeInTheDocument();
    expect(screen.getByText("Talent")).toBeInTheDocument();
  });
});

const target: AdminUser = {
  id: "11111111-1111-1111-1111-111111111111",
  first_name: "Mutale",
  last_name: "Banda",
  full_name: "Mutale Banda",
  email: "mutale@example.org",
  email_verified: true,
  status: "active",
  suspended_at: null,
  last_login_at: null,
  created_at: null,
  roles: [{ slug: "youth", name: "Youth" }, { slug: "iaz_staff", name: "IAZ Staff" }],
  can: { suspend: true, reactivate: false, assign_roles: true },
};

const roles: AdminRole[] = [
  { slug: "youth", name: "Youth", description: "", workspace: "talent", assignable: true },
  { slug: "mentor", name: "Mentor", description: "", workspace: "mentor", assignable: true },
  { slug: "iaz_staff", name: "IAZ Staff", description: "", workspace: "admin", assignable: false },
];

describe("AdminUserActions", () => {
  beforeEach(() => {
    put.mockReset().mockResolvedValue({});
    post.mockReset().mockResolvedValue({});
  });

  it("follows the API's `can` flags: no controls when nothing is allowed", () => {
    render(<AdminUserActions user={{ ...target, can: { suspend: false, reactivate: false, assign_roles: false } }} roles={roles} />);
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
    expect(screen.getByRole("status")).toHaveTextContent(/view this account but not change it/);
  });

  it("locks roles the admin may not change and still keeps them on save", async () => {
    render(<AdminUserActions user={target} roles={roles} />);
    expect(screen.getByRole("checkbox", { name: /IAZ Staff/ })).toBeDisabled();

    fireEvent.click(screen.getByRole("checkbox", { name: /Mentor/ }));
    fireEvent.click(screen.getByRole("button", { name: "Save roles" }));

    await waitFor(() => expect(put).toHaveBeenCalled());
    const [path, body] = put.mock.calls[0] as [string, { roles: string[] }];
    expect(path).toBe(`/admin/users/${target.id}/roles`);
    expect(body.roles.sort()).toEqual(["iaz_staff", "mentor", "youth"]);
    expect(navigation.router.refresh).toHaveBeenCalled();
  });

  it("sends the suspension reason and reports server refusals", async () => {
    rejectWith(new ApiError(403, "This action is unauthorized."));
    render(<AdminUserActions user={target} roles={roles} />);

    fireEvent.change(screen.getByLabelText(/Reason/), { target: { value: "Reported spam" } });
    fireEvent.click(screen.getByRole("button", { name: "Suspend account" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("You are not allowed to do that for this account.");
    expect(post).toHaveBeenCalledWith(`/admin/users/${target.id}/suspend`, { reason: "Reported spam" });
  });
});

describe("workspace shell", () => {
  it("labels every planned feature as coming soon, with no numbers", () => {
    const { container } = render(
      <PlannedFeatures items={[{ title: "Talent profile", description: "Show your skills." }]} />,
    );
    expect(screen.getByText("Coming soon")).toBeInTheDocument();
    expect(container.textContent).not.toMatch(/\d/);
  });

  it("access-denied view is announced and links back to the user's workspace", () => {
    render(<AccessDenied />);
    expect(screen.getByRole("alert")).toHaveTextContent("You do not have access to this workspace");
    expect(screen.getByRole("link", { name: "Go to my workspace" })).toHaveAttribute("href", "/app");
  });
});
