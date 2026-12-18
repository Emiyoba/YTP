import { render, screen, within } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { AdminProviders } from "@/components/learning/admin-providers";
import { OrgLearning } from "@/components/learning/org-learning";
import { TrainerProvider } from "@/components/learning/trainer-provider";
import { adminTools } from "@/lib/admin-tools";
import type { SessionUser } from "@/lib/auth/types";
import type { LearningProvider, OrgLearningState, StaffProvider } from "@/lib/learning";

const provider = (over: Partial<LearningProvider> = {}): LearningProvider => ({
  id: "p1",
  kind: "organisation",
  public_name: "Kitwe Skills Academy",
  about: null,
  status: "requested",
  reason: null,
  decided_at: null,
  created_at: "2026-12-15T10:00:00Z",
  updated_at: "2026-12-15T10:00:00Z",
  ...over,
});

const orgState = (over: Partial<OrgLearningState> = {}): OrgLearningState => ({
  organisation: { id: "o1", name: "Kitwe Skills Trust", verified: true, suspended: false },
  blocked_reason: null,
  provider: null,
  your_keys: [],
  you_are_owner: true,
  you_can_manage: true,
  ...over,
});

const keyLabels = [
  { key: "learning.manager" as const, label: "Learning manager" },
  { key: "learning.instructor" as const, label: "Instructor" },
  { key: "learning.reporting" as const, label: "Learning reports" },
];

describe("trainer provider record (M8.2)", () => {
  it("offers to create the record when there is none", () => {
    render(<TrainerProvider initial={null} />);
    const form = screen.getByRole("form", { name: "Create your provider record" });
    expect(within(form).getByRole("textbox", { name: "Name shown to learners" })).toHaveValue("");
    expect(within(form).getByRole("button", { name: "Create my provider record" })).toBeEnabled();
  });

  it("shows a suspended record's reason and no form", () => {
    render(<TrainerProvider initial={provider({ kind: "trainer", status: "suspended", reason: "Reported content is being checked." })} />);
    expect(screen.getByText("Suspended by YTP")).toBeInTheDocument();
    expect(screen.getByText(/Reported content is being checked\./)).toBeInTheDocument();
    expect(screen.queryByRole("form")).toBeNull();
  });
});

describe("organisation learning (M8.2)", () => {
  it("asks YTP when the organisation may, and says why not when it may not", () => {
    const { unmount } = render(<OrgLearning initial={orgState()} members={[]} keyLabels={keyLabels} />);
    expect(screen.getByRole("form", { name: "Ask YTP to approve this organisation as a learning provider" })).toBeInTheDocument();
    unmount();
    render(<OrgLearning initial={orgState({ blocked_reason: "Only organisations verified by YTP can become learning providers." })} members={[]} keyLabels={keyLabels} />);
    expect(screen.getByText("Only organisations verified by YTP can become learning providers.")).toBeInTheDocument();
    expect(screen.queryByRole("form", { name: /Ask YTP/ })).toBeNull();
  });

  it("members without the manager permission only read, and keys are disabled for them", () => {
    render(
      <OrgLearning
        initial={orgState({ you_are_owner: false, you_can_manage: false, provider: provider({ status: "refused", reason: "Please describe your courses." }) })}
        members={[{ member_id: "m1", name: "Ada Banda", email: "ada@example.org", role: "recruiter", keys: ["learning.instructor"] }]}
        keyLabels={keyLabels}
      />,
    );
    expect(screen.getByText(/Please describe your courses\./)).toBeInTheDocument();
    expect(screen.getByText("Only an owner or a member with the Learning manager permission can change this.")).toBeInTheDocument();
    const keys = screen.getByRole("form", { name: "Learning permissions of Ada Banda" });
    expect(within(keys).getByRole("checkbox", { name: /^Instructor/ })).toBeChecked();
    expect(within(keys).getByRole("checkbox", { name: /^Instructor/ })).toBeDisabled();
    expect(within(keys).queryByRole("button")).toBeNull();
  });
});

describe("staff provider decisions (M8.2)", () => {
  const staffProvider = (status: StaffProvider["status"]): StaffProvider => ({
    ...provider({ status }),
    organisation: { id: "o1", name: "Kitwe Skills Trust", verified: true, suspended: false },
    trainer: null,
  });

  it("offers only the moves the state allows", () => {
    render(<AdminProviders initial={[staffProvider("requested"), staffProvider("approved"), staffProvider("suspended"), staffProvider("refused")].map((p, i) => ({ ...p, id: `p${i}`, public_name: `Provider ${i}` }))} />);
    const names = screen.getAllByRole("button").map((b) => b.textContent);
    expect(names).toEqual(["Approve Provider 0", "Refuse Provider 0", "Suspend Provider 1", "Reinstate Provider 2"]);
    expect(screen.getByRole("textbox", { name: /Reason, if you refuse/ })).toBeInTheDocument();
  });

  it("the Learning tools follow the staff member's permissions (M8.2, M8.4, M8.10)", () => {
    const user = (permissions: string[]) =>
      ({
        id: "s1", first_name: "Ada", last_name: "Staff", full_name: "Ada Staff", email: "ada@example.org", email_verified: true, status: "active",
        roles: [], permissions, workspaces: [{ slug: "admin", name: "Administration" }], active_workspace: "admin",
      }) satisfies SessionUser;
    expect(adminTools(user(["learning.providers.manage"])).map((t) => t.title)).toEqual(["Learning providers", "Course categories", "Video hosts"]);
    expect(adminTools(user(["learning.review"])).map((t) => t.title)).toEqual(["Course reviews"]);
    // M8.10 (N13, N8): the dashboard and moderation have their own permissions.
    expect(adminTools(user(["learning.monitor"])).map((t) => t.title)).toEqual(["Learning dashboard"]);
    expect(adminTools(user(["learning.moderate"])).map((t) => t.title)).toEqual(["Learning moderation"]);
  });
});
