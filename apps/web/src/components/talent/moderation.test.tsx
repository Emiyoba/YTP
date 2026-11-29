import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { EntryModeration, TalentLanguageEntry, TalentSkillEntry } from "@/lib/auth/types";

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
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn() }) }));

const { ApiError } = await import("@/lib/api-client");
const { ModerationNotice } = await import("./moderation-notice");
const { SkillsManager } = await import("./skills-manager");
const { LanguagesManager } = await import("./languages-manager");
const { appealStatusLabel, formatDate, formatDateTime, moderationText } = await import("@/lib/talent-labels");

const HIDDEN_SKILL =
  "This skill is hidden from other users because it may not comply with YTP's content guidelines. You can edit it or request a review.";
const HIDDEN_LANGUAGE =
  "This language is hidden from other users because it may not comply with YTP's content guidelines. You can edit it or request a review.";
const EXCEPTION =
  "This entry was reviewed and approved for visibility. This exception applies only to this entry and its current wording. Editing the entry ends the exception.";
const LIMIT = "You can request up to 10 reviews in any 24 hours.";

const hidden = (appeal: EntryModeration["appeal"] = null): EntryModeration => ({ hidden_from_others: true, exception: false, appeal });
const selfDeclared = { status: "self_declared", label: "Self-declared" };
const skill = (moderation?: EntryModeration, overrides: Partial<TalentSkillEntry> = {}): TalentSkillEntry => ({
  id: "sk1",
  name: "Restricted wording",
  source: "custom",
  skill: null,
  custom_name: "Restricted wording",
  catalogue_match: null,
  proficiency: "intermediate",
  experience: null,
  is_top: false,
  verification: selfDeclared,
  moderation,
  ...overrides,
});
const language = (moderation?: EntryModeration): TalentLanguageEntry => ({
  id: "la1",
  name: "Restricted language",
  source: "custom",
  language: null,
  custom_name: "Restricted language",
  catalogue_match: null,
  mode: "spoken",
  level: "fluent",
  written: "none",
  is_first_language: false,
  position: 0,
  verification: selfDeclared,
  moderation,
});

function notice(moderation: EntryModeration | undefined, kind: "skill" | "language" = "skill", onRequested = vi.fn()) {
  return render(<ModerationNotice kind={kind} entryId="sk1" entryName="Restricted wording" moderation={moderation} onRequested={onRequested} />);
}

beforeEach(() => {
  Object.values(api).forEach((m) => m.mockReset());
});

describe("moderation labels and dates (D-082 items 7–8)", () => {
  it("maps exactly the five statuses and never shows another value", () => {
    expect(["pending", "upheld", "exception_granted", "withdrawn", "superseded"].map(appealStatusLabel)).toEqual([
      "Review requested",
      "Reviewed — remains hidden",
      "Approved for visibility",
      "Withdrawn",
      "Closed — wording changed",
    ]);
    for (const unknown of ["redacted", "", "toString", "__proto__", "PENDING"]) {
      expect(appealStatusLabel(unknown)).toBe("Status unavailable");
    }
  });

  it("formats en-GB dates without shifting calendar dates and includes the time for timestamps", () => {
    expect(formatDate("2026-11-29")).toBe("29 Nov 2026");
    expect(formatDateTime("2026-12-01T09:30:00Z")).toMatch(/^\d{1,2} (Nov|Dec) 2026, \d{2}:\d{2}$/);
    expect(formatDate("not a date")).toBe("");
  });
});

describe("ModerationNotice (rule 4 notices)", () => {
  it("renders nothing for entries that are not hidden or have no status", () => {
    expect(notice(undefined).container).toBeEmptyDOMElement();
    expect(notice({ hidden_from_others: false, exception: false, appeal: null }).container).toBeEmptyDOMElement();
  });

  it("shows the exact hidden notice for skills and languages, with a review action and no withdrawal", () => {
    const { container, unmount } = notice(hidden());
    expect(screen.getByText(HIDDEN_SKILL)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Request a review of Restricted wording" })).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /withdraw/i })).not.toBeInTheDocument();
    expect(container.textContent).not.toMatch(/IAZ/);
    unmount();

    notice(hidden(), "language");
    expect(screen.getByText(HIDDEN_LANGUAGE)).toBeInTheDocument();
  });

  it("shows a pending review with the case reference and no further request or withdrawal", () => {
    notice(hidden({ status: "pending", case_reference: "MOD-7K3Q9X", decision_note_for_owner: null }));
    expect(screen.getByText(moderationText.reviewRequested)).toBeInTheDocument();
    expect(screen.getByText(/Case reference: MOD-7K3Q9X/)).toBeInTheDocument();
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
  });

  it("shows the decision note after an upheld review and allows another request", () => {
    notice(hidden({ status: "upheld", case_reference: "MOD-AAAAAA", decision_note_for_owner: "The wording still breaks the guidelines." }));
    expect(screen.getByText("The wording still breaks the guidelines.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Request a review/ })).toBeInTheDocument();
  });

  it("shows the exact exception notice without any review action", () => {
    const { container } = notice({ hidden_from_others: false, exception: true, appeal: { status: "exception_granted", case_reference: "MOD-BBBBBB", decision_note_for_owner: null } });
    expect(screen.getByText(EXCEPTION)).toBeInTheDocument();
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
    expect(container.textContent).not.toMatch(/IAZ/);
  });
});

describe("review request form (rule 7)", () => {
  async function openForm(onRequested = vi.fn()) {
    notice(hidden(), "skill", onRequested);
    fireEvent.click(screen.getByRole("button", { name: "Request a review of Restricted wording" }));
    return screen.getByRole("form", { name: "Request a review of Restricted wording" });
  }

  it("shows the limit text and a counted, 500-character optional message, and posts to the owner endpoint", async () => {
    const onRequested = vi.fn();
    const form = await openForm(onRequested);
    expect(within(form).getByText(LIMIT)).toBeInTheDocument();
    const box = within(form).getByLabelText("Message for the reviewer (optional)");
    expect(box).toHaveAttribute("maxLength", "500");
    fireEvent.change(box, { target: { value: "It is my company name." } });
    expect(within(form).getByText("22 of 500 characters")).toBeInTheDocument();

    api.post.mockResolvedValueOnce({ data: {} });
    fireEvent.submit(form);
    await waitFor(() => expect(onRequested).toHaveBeenCalledWith("Review requested for Restricted wording."));
    expect(api.post).toHaveBeenCalledWith("/me/talent/skills/sk1/appeal", { message: "It is my company name." });
  });

  it("sends no message field when the message is left empty", async () => {
    const form = await openForm();
    api.post.mockResolvedValueOnce({ data: {} });
    fireEvent.submit(form);
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/talent/skills/sk1/appeal", {}));
  });

  it("links a message validation error to the field and shows entry errors as an alert", async () => {
    let form = await openForm();
    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid.", { message: ["The message must not be greater than 500 characters."] }));
    fireEvent.submit(form);
    const error = await within(form).findByText("The message must not be greater than 500 characters.");
    expect(within(form).getByLabelText("Message for the reviewer (optional)").getAttribute("aria-describedby")).toContain(error.id);
    expect(within(form).queryByRole("alert")).not.toBeInTheDocument();

    api.post.mockRejectedValueOnce(new ApiError(422, "Invalid.", { entry: ["A review is already pending for this entry."] }));
    form = screen.getByRole("form", { name: "Request a review of Restricted wording" });
    fireEvent.submit(form);
    expect(await within(form).findByRole("alert")).toHaveTextContent("A review is already pending for this entry.");
  });

  it("shows when the user can try again after the daily limit (429 with retry_at)", async () => {
    const form = await openForm();
    api.post.mockRejectedValueOnce(new ApiError(429, LIMIT, {}, undefined, "2026-12-01T09:30:00Z"));
    fireEvent.submit(form);
    expect(await within(form).findByRole("alert")).toHaveTextContent(`${LIMIT} You can request another review after ${formatDateTime("2026-12-01T09:30:00Z")}.`);
  });

  it("explains a missing entry (404) and other failures", async () => {
    const form = await openForm();
    api.post.mockRejectedValueOnce(new ApiError(404, "Not found."));
    fireEvent.submit(form);
    expect(await within(form).findByRole("alert")).toHaveTextContent("This entry no longer exists. Refresh the page and try again.");

    api.post.mockRejectedValueOnce(new ApiError(409, "This entry already has an active exception."));
    fireEvent.submit(form);
    await waitFor(() => expect(within(form).getByRole("alert")).toHaveTextContent("This entry already has an active exception."));

    api.post.mockRejectedValueOnce(new ApiError(500, "Server Error"));
    fireEvent.submit(form);
    await waitFor(() => expect(within(form).getByRole("alert")).toHaveTextContent("Something went wrong on our side. Please try again."));
  });

  it("can be cancelled", async () => {
    await openForm();
    fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
    expect(screen.queryByRole("form")).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Request a review/ })).toBeInTheDocument();
  });
});

describe("notices in the Skills and Languages managers", () => {
  it("shows the notice on a skill card, requests a review and reloads to the pending state", async () => {
    render(<SkillsManager initial={[skill(hidden())]} limit={50} topLimit={5} />);
    const card = screen.getByRole("list", { name: "Your skills" });
    expect(within(card).getByText(HIDDEN_SKILL)).toBeInTheDocument();
    expect(within(card).getByText("Self-declared")).toBeInTheDocument();

    fireEvent.click(within(card).getByRole("button", { name: "Request a review of Restricted wording" }));
    api.post.mockResolvedValueOnce({ data: {} });
    api.get.mockResolvedValueOnce({ data: [skill(hidden({ status: "pending", case_reference: "MOD-PEND01", decision_note_for_owner: null }))] });
    fireEvent.submit(screen.getByRole("form", { name: "Request a review of Restricted wording" }));

    expect(await screen.findByText(/Case reference: MOD-PEND01/)).toBeInTheDocument();
    // Announced through the page's status message (the search box has its own status region too).
    expect(screen.getAllByRole("status").some((s) => s.textContent === "Review requested for Restricted wording.")).toBe(true);
    expect(api.get).toHaveBeenCalledWith("/me/talent/skills");
  });

  it("keeps the Self-declared label alongside an exception", () => {
    render(<SkillsManager initial={[skill({ hidden_from_others: false, exception: true, appeal: null })]} limit={50} topLimit={5} />);
    expect(screen.getByText(EXCEPTION)).toBeInTheDocument();
    expect(screen.getByText("Self-declared")).toBeInTheDocument();
  });

  it("shows the language notice and posts to the language endpoint", async () => {
    render(<LanguagesManager initial={[language(hidden())]} languages={[]} limit={15} />);
    expect(screen.getByText(HIDDEN_LANGUAGE)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Request a review of Restricted language" }));
    api.post.mockResolvedValueOnce({ data: {} });
    api.get.mockResolvedValueOnce({ data: [language(hidden({ status: "pending", case_reference: "MOD-LANG01", decision_note_for_owner: null }))] });
    fireEvent.submit(screen.getByRole("form", { name: "Request a review of Restricted language" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/me/talent/languages/la1/appeal", {}));
  });

  it("renders unchanged cards when entries have no moderation status", () => {
    render(<SkillsManager initial={[skill(undefined, { name: "Python", custom_name: "Python" })]} limit={50} topLimit={5} />);
    expect(screen.queryByText(/hidden from other users/)).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Request a review/ })).not.toBeInTheDocument();
  });
});
