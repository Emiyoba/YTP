import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { CatalogueCategory, CatalogueSkill, CatalogueTermRow, TalentLanguageEntry, TalentSkillEntry } from "@/lib/auth/types";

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

const { TermReview, SkillEditor, CategoryManager } = await import("./catalogue-admin");
const { SkillsManager } = await import("@/components/talent/skills-manager");
const { LanguagesManager } = await import("@/components/talent/languages-manager");

const categories: CatalogueCategory[] = [
  { id: "c1", slug: "creative-media", name: "Creative arts, design and media", description: "Arts", status: "active", sort_order: 0, skill_count: 18 },
  { id: "c2", slug: "old", name: "Old category", description: "Old", status: "retired", sort_order: 1, skill_count: 0 },
];
const openRow: CatalogueTermRow = { term_key: "chitenge printing", sample: "Chitenge printing", users: 4, status: "open", result: null, reviewed_at: null, note: null };
const skill = (overrides: Partial<CatalogueSkill> = {}): CatalogueSkill => ({
  id: "s1",
  slug: "google-workspace",
  name: "Google Workspace",
  category: { id: "c1", name: "Creative arts, design and media" },
  type: "technical",
  description: null,
  status: "active",
  source: "iaz",
  aliases: [{ id: "a1", alias: "G Suite" }],
  replaced_by: null,
  updated_at: null,
  ...overrides,
});
const selfDeclared = { status: "self_declared", label: "Self-declared" };

beforeEach(() => {
  Object.values(api).forEach((m) => m.mockReset());
});

describe("TermReview (anonymous custom terms)", () => {
  it("shows the wording and a count only, and adds it as a new skill with the term key", async () => {
    api.post.mockResolvedValue({});
    render(<TermReview kind="skill" rows={[openRow]} threshold={3} categories={categories} languages={[]} />);
    const item = screen.getByRole("list", { name: "Custom terms" }).querySelector("li")!;
    expect(item).toHaveTextContent("“Chitenge printing”");
    expect(item).toHaveTextContent("Used by 4 people");

    fireEvent.click(screen.getByRole("button", { name: "Add as a new skill: “Chitenge printing”" }));
    const form = screen.getByRole("form", { name: "Add “Chitenge printing” as a new skill" });
    expect(within(form).getByLabelText("Standard name")).toHaveValue("Chitenge printing");
    expect(within(form).queryByRole("option", { name: "Old category" })).toBeNull();
    fireEvent.change(within(form).getByLabelText("Standard name"), { target: { value: "Chitenge fabric printing" } });
    fireEvent.change(within(form).getByLabelText("Category"), { target: { value: "c1" } });
    fireEvent.click(within(form).getByRole("button", { name: "Add skill" }));

    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/admin/catalogue-terms/skill/add", {
        term_key: "chitenge printing",
        name: "Chitenge fabric printing",
        skill_category_id: "c1",
        skill_type: "technical",
        description: null,
      }),
    );
    expect(await screen.findByText(/No one's profile was changed/)).toBeInTheDocument();
  });

  it("dismisses with an optional note, and reopens dismissed terms", async () => {
    api.post.mockResolvedValue({});
    const { rerender } = render(<TermReview kind="skill" rows={[openRow]} threshold={3} categories={categories} languages={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "Dismiss: “Chitenge printing”" }));
    const form = screen.getByRole("form", { name: "Dismiss “Chitenge printing”" });
    expect(within(form).getByText("Dismissing changes nothing on anyone's profile.")).toBeInTheDocument();
    fireEvent.change(within(form).getByLabelText("Internal note (optional)"), { target: { value: "Job title" } });
    fireEvent.click(within(form).getByRole("button", { name: "Dismiss term" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/catalogue-terms/skill/dismiss", { term_key: "chitenge printing", note: "Job title" }));

    rerender(<TermReview kind="skill" rows={[{ ...openRow, status: "dismissed", users: null, note: "Job title" }]} threshold={3} categories={categories} languages={[]} />);
    expect(screen.getByText(/Used by fewer than 3 people now/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Reopen: “Chitenge printing”" }));
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith("/admin/catalogue-terms/skill/reopen", { term_key: "chitenge printing" }));
  });

  it("links a language term to a listed language (languages are never created here)", async () => {
    api.post.mockResolvedValue({});
    render(
      <TermReview
        kind="language"
        rows={[{ ...openRow, term_key: "cinyanja", sample: "Cinyanja" }]}
        threshold={3}
        categories={categories}
        languages={[{ id: "l-ny", slug: "nyanja", name: "Nyanja" }]}
      />,
    );
    expect(screen.queryByRole("button", { name: /as a new skill/ })).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Link to an existing language: “Cinyanja”" }));
    expect(screen.getByRole("button", { name: "Confirm link" })).toBeDisabled();
    fireEvent.change(screen.getByLabelText("Listed language"), { target: { value: "l-ny" } });
    fireEvent.click(screen.getByRole("button", { name: "Confirm link" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/catalogue-terms/language/alias", { term_key: "cinyanja", language_id: "l-ny" }));
  });

  it("explains the empty state without implying any user is waiting for approval", () => {
    render(<TermReview kind="skill" rows={[]} threshold={3} categories={categories} languages={[]} />);
    expect(screen.getByText("Terms appear once at least 3 people use the same wording.")).toBeInTheDocument();
  });
});

describe("SkillEditor", () => {
  it("retires a skill with a replacement chosen from active skills", async () => {
    api.get.mockResolvedValue({ data: [skill({ id: "s2", name: "Computer literacy" }), skill()] });
    api.patch.mockResolvedValue({ data: skill({ status: "retired", replaced_by: { id: "s2", name: "Computer literacy" } }) });
    render(<SkillEditor skill={skill()} categories={categories} />);
    expect(screen.getByText("Identifier: google-workspace (never changes)")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("radio", { name: "Retired" }));
    fireEvent.change(screen.getByRole("combobox", { name: "Replacement skill" }), { target: { value: "comp" } });
    const listbox = (await screen.findByRole("option", { name: /Computer literacy/ })).closest<HTMLElement>('[role="listbox"]')!;
    const options = within(listbox).getAllByRole("option");
    expect(options.map((o) => o.textContent)).toEqual(["Computer literacyCreative arts, design and media"]); // itself excluded, no "add your own"
    fireEvent.click(options[0]);
    expect(screen.getByText(/Replaced by/)).toHaveTextContent("Replaced by Computer literacy");
    fireEvent.click(screen.getByRole("button", { name: "Save skill" }));

    await waitFor(() =>
      expect(api.patch).toHaveBeenCalledWith("/admin/skills/s1", expect.objectContaining({ status: "retired", replaced_by_skill_id: "s2" })),
    );
    expect(await screen.findByText("Skill saved. Profiles that use it keep their entries.")).toBeInTheDocument();
  });

  it("adds and removes aliases", async () => {
    api.post.mockResolvedValue({ data: skill({ aliases: [{ id: "a1", alias: "G Suite" }, { id: "a2", alias: "Google Docs" }] }) });
    api.delete.mockResolvedValue(undefined);
    render(<SkillEditor skill={skill()} categories={categories} />);
    fireEvent.change(screen.getByLabelText("New alias"), { target: { value: "Google Docs" } });
    fireEvent.click(screen.getByRole("button", { name: "Add alias" }));
    await waitFor(() => expect(api.post).toHaveBeenCalledWith("/admin/skills/s1/aliases", { alias: "Google Docs" }));
    fireEvent.click(await screen.findByRole("button", { name: "Remove alias G Suite" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/admin/skills/s1/aliases/a1"));
  });
});

describe("CategoryManager", () => {
  it("lists categories with counts and offers retirement, not deletion", () => {
    render(<CategoryManager categories={categories} />);
    expect(screen.getByText("18 skills")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Edit Creative arts, design and media" }));
    expect(screen.getByRole("option", { name: "Retired" })).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /delete/i })).toBeNull();
  });
});

describe("Profile link prompts (user's choice only)", () => {
  const custom = (overrides: Partial<TalentSkillEntry> = {}): TalentSkillEntry => ({
    id: "k1",
    name: "CHITENGE PRINTING",
    source: "custom",
    skill: null,
    custom_name: "CHITENGE PRINTING",
    catalogue_match: { id: "s9", name: "Chitenge fabric printing" },
    proficiency: "advanced",
    experience: null,
    is_top: false,
    verification: selfDeclared,
    ...overrides,
  });

  it("offers the catalogue skill and links only when the user asks", async () => {
    api.patch.mockResolvedValue({});
    api.get.mockResolvedValue({ data: [] });
    render(<SkillsManager initial={[custom()]} limit={50} topLimit={5} />);
    expect(screen.getByText(/This skill is now in the catalogue as Chitenge fabric printing\. You can keep your/)).toBeInTheDocument();
    expect(api.patch).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: "Use Chitenge fabric printing (catalogue skill) instead of CHITENGE PRINTING" }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith("/me/talent/skills/k1", { skill_id: "s9" }));
  });

  it("offers a listed language for a custom language", async () => {
    api.patch.mockResolvedValue({});
    api.get.mockResolvedValue({ data: [] });
    const entry: TalentLanguageEntry = {
      id: "g1",
      name: "Cinyanja",
      source: "custom",
      language: null,
      custom_name: "Cinyanja",
      catalogue_match: { id: "l-ny", name: "Nyanja" },
      mode: "spoken",
      level: "fluent",
      written: "basic",
      is_first_language: true,
      position: 0,
      verification: selfDeclared,
    };
    render(<LanguagesManager initial={[entry]} languages={[]} limit={15} />);
    fireEvent.click(screen.getByRole("button", { name: "Use Nyanja (listed language) instead of Cinyanja" }));
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith("/me/talent/languages/g1", { language_id: "l-ny" }));
  });
});
