import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { Completeness, PrivacyState, ReferenceOption } from "@/lib/auth/types";
import { navigation } from "../../../vitest.setup";

const put = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a), post: vi.fn(), patch: vi.fn(), get: vi.fn() },
}));

const { ApiError } = await import("@/lib/api-client");
const { ProfileCompletion } = await import("./profile-completion");
const { PersonalProfileForm } = await import("./personal-profile-form");
const { PrivacySettings } = await import("./privacy-settings");

const note =
  "This shows how much of the currently available sections of your profile is filled in. It is not a rating of you or your employability. It can change when new sections open.";

const completeness = (done: number): Completeness => ({
  percent: Math.floor((done * 100) / 7),
  completed: done,
  total: 7,
  note,
  items: ["category", "headline", "bio", "location", "availability", "career_interests", "industries"].map((key, i) => ({
    key,
    label: `Item ${key}`,
    done: i < done,
    section: "personal",
    href: "/app/talent/profile/personal",
  })),
});

const provinces: ReferenceOption[] = [{ id: "p1", slug: "lusaka", name: "Lusaka" }];
const industries: ReferenceOption[] = Array.from({ length: 7 }, (_, i) => ({ id: `i${i}`, slug: `s${i}`, name: `Industry ${i}` }));

describe("ProfileCompletion", () => {
  it("shows an accessible progress bar, the not-a-rating note and next steps", () => {
    render(<ProfileCompletion completeness={completeness(2)} />);

    const bar = screen.getByRole("progressbar", { name: "Profile completion" });
    expect(bar).toHaveAttribute("aria-valuenow", "28");
    expect(bar.getAttribute("aria-valuetext")).toContain("currently available profile sections");
    expect(screen.getByText(note)).toBeInTheDocument();
    expect(screen.getAllByRole("link")).toHaveLength(3); // up to 3 suggested steps
  });

  it("never describes the person with score or rating language", () => {
    const { container } = render(<ProfileCompletion completeness={completeness(7)} />);
    const text = container.textContent ?? "";
    expect(text).not.toMatch(/\bscore\b|employability score|your rating|rated/i);
    expect(text).toMatch(/not a rating of you or your employability/);
    expect(screen.getByText("All currently available sections are filled in.")).toBeInTheDocument();
  });
});

describe("PersonalProfileForm", () => {
  beforeEach(() => {
    put.mockReset();
  });

  it("has no visibility control (privacy is changed only in Privacy)", () => {
    render(<PersonalProfileForm profile={null} provinces={provinces} industries={industries} />);
    expect(screen.queryByText(/discoverable/i)).not.toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Privacy" })).toHaveAttribute("href", "/app/talent/profile/privacy");
  });

  it("saves an incomplete profile with only the required choices", async () => {
    put.mockResolvedValue({});
    render(<PersonalProfileForm profile={null} provinces={provinces} industries={industries} />);

    fireEvent.click(screen.getByRole("radio", { name: "Student" }));
    fireEvent.click(screen.getByRole("radio", { name: "Within 1 month" }));
    fireEvent.click(screen.getByRole("button", { name: "Save profile" }));

    await waitFor(() => expect(put).toHaveBeenCalled());
    const [path, body] = put.mock.calls[0] as [string, Record<string, unknown>];
    expect(path).toBe("/me/talent-profile");
    expect(body).toMatchObject({ category: "student", availability: "within_1_month", industries: [], career_interests: [] });
    expect(body).not.toHaveProperty("visibility");
    expect(await screen.findByText(/You can come back and add more at any time/)).toBeInTheDocument();
    expect(navigation.router.refresh).toHaveBeenCalled();
  });

  it("limits industries to five and career interests to unique entries", () => {
    render(<PersonalProfileForm profile={null} provinces={provinces} industries={industries} />);
    const group = screen.getByRole("group", { name: "Preferred industries" });
    const boxes = within(group).getAllByRole("checkbox");
    boxes.slice(0, 5).forEach((b) => fireEvent.click(b));
    expect(boxes[5]).toBeDisabled();

    const input = screen.getByLabelText("Add a career interest");
    fireEvent.change(input, { target: { value: "Nurse" } });
    fireEvent.click(screen.getByRole("button", { name: "Add" }));
    fireEvent.change(input, { target: { value: "nurse" } });
    fireEvent.click(screen.getByRole("button", { name: "Add" }));
    expect(within(screen.getByRole("list", { name: "Your career interests" })).getAllByRole("listitem")).toHaveLength(1);
  });

  it("shows the API's field errors next to the fields", async () => {
    put.mockImplementation(() => Promise.reject(new ApiError(422, "Invalid", { category: ["Choose your career stage."] })));
    render(<PersonalProfileForm profile={null} provinces={provinces} industries={industries} />);
    fireEvent.click(screen.getByRole("button", { name: "Save profile" }));
    expect(await screen.findByText("Choose your career stage.")).toBeInTheDocument();
    expect(screen.getByRole("alert")).toHaveTextContent("Please correct the highlighted fields.");
  });
});

const privacy = (overrides: Partial<PrivacyState> = {}): PrivacyState => ({
  has_profile: true,
  visibility: "private",
  employer_discovery_active: true,
  findable: false,
  consent: { purpose: "employer_discovery", granted: false, granted_at: null, policy_version: null, current_policy_accepted: false },
  policy: { version: "2", title: "Let verified employers on YTP find my profile", text: "Paragraph one.\n\nParagraph two." },
  ...overrides,
});

describe("PrivacySettings", () => {
  beforeEach(() => {
    put.mockReset();
  });

  it("says what employers can see: the profile when findable, nothing otherwise", () => {
    const agreed = { ...privacy().consent, granted: true, granted_at: "2026-12-04T10:00:00Z", policy_version: "2", current_policy_accepted: true };
    const { unmount } = render(<PrivacySettings state={privacy({ visibility: "discoverable", findable: true, consent: agreed })} history={[]} />);
    expect(screen.getByText("Agreed to employer discovery")).toBeInTheDocument();
    expect(screen.getByText("Your profile.")).toBeInTheDocument();
    expect(screen.getByText(/People working for verified organisations on YTP can find and open it/)).toBeInTheDocument();
    expect(screen.getByText(/Never shared by this choice/)).toBeInTheDocument();
    unmount();

    render(<PrivacySettings state={privacy()} history={[]} />);
    expect(screen.getByText("Nothing.")).toBeInTheDocument();
    expect(screen.getByText(/Your profile is private/)).toBeInTheDocument();
  });

  it("asks again when the agreement was to an older statement version", async () => {
    put.mockResolvedValue({});
    const old = { ...privacy().consent, granted: true, granted_at: "2026-11-28T10:00:00Z", policy_version: "1", current_policy_accepted: false };
    render(<PrivacySettings state={privacy({ visibility: "discoverable", consent: old })} history={[]} />);
    expect(screen.getByText(/The statement has changed since you agreed/)).toBeInTheDocument();
    expect(screen.getByText(/You agreed to statement version 1/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("checkbox", { name: /I have read this statement/ }));
    fireEvent.click(screen.getByRole("button", { name: "Record my agreement" }));
    await waitFor(() =>
      expect(put).toHaveBeenCalledWith("/me/privacy", { visibility: "discoverable", consent: { policy_version: "2", agreed: true } }),
    );
    fireEvent.click(screen.getByRole("button", { name: "Make my profile private instead" }));
    await waitFor(() => expect(put).toHaveBeenLastCalledWith("/me/privacy", { visibility: "private", consent: undefined }));
  });

  it("only records agreement after the statement is explicitly accepted", async () => {
    put.mockResolvedValue({});
    render(<PrivacySettings state={privacy()} history={[]} />);

    const button = screen.getByRole("button", { name: "Record my agreement" });
    expect(button).toBeDisabled();
    fireEvent.click(screen.getByRole("checkbox", { name: /I have read this statement/ }));
    fireEvent.click(button);

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith("/me/privacy", { visibility: "discoverable", consent: { policy_version: "2", agreed: true } }),
    );
  });

  it("withdraws back to private", async () => {
    put.mockResolvedValue({});
    render(<PrivacySettings state={privacy({ visibility: "discoverable", findable: true, consent: { ...privacy().consent, granted: true, policy_version: "2", current_policy_accepted: true } })} history={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "Withdraw and make my profile private" }));
    await waitFor(() => expect(put).toHaveBeenCalledWith("/me/privacy", { visibility: "private", consent: undefined }));
  });

  it("cannot agree before a profile exists and explains completing never requires discovery", () => {
    render(<PrivacySettings state={privacy({ has_profile: false })} history={[]} />);
    expect(screen.getByRole("checkbox", { name: /I have read this statement/ })).toBeDisabled();
    expect(screen.getByText(/Completing your profile never requires making it discoverable/)).toBeInTheDocument();
  });

  it("lists the owner's consent history", () => {
    render(
      <PrivacySettings
        state={privacy()}
        history={[
          { id: "2", purpose: "employer_discovery", action: "withdrawn", policy_version: "1", channel: "web", created_at: "2026-11-28T11:00:00Z" },
          { id: "1", purpose: "employer_discovery", action: "granted", policy_version: "1", channel: "web", created_at: "2026-11-28T10:00:00Z" },
        ]}
      />,
    );
    expect(screen.getByText("Only you can see this list.")).toBeInTheDocument();
    expect(screen.getByText("Withdrew agreement")).toBeInTheDocument();
    expect(screen.getByText("Agreed to employer discovery")).toBeInTheDocument();
  });
});
