import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ReferenceOption, TalentLanguageEntry, TalentSkillEntry } from "@/lib/auth/types";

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

const { TermCombobox } = await import("./term-combobox");
const { SkillsManager } = await import("./skills-manager");
const { LanguagesManager } = await import("./languages-manager");
const { describeLanguage } = await import("@/lib/talent-labels");

const selfDeclared = { status: "self_declared", label: "Self-declared" };
const skill = (id: string, name: string, overrides: Partial<TalentSkillEntry> = {}): TalentSkillEntry => ({
  id,
  name,
  source: "custom",
  skill: null,
  custom_name: name,
  catalogue_match: null,
  proficiency: "intermediate",
  experience: null,
  is_top: false,
  verification: selfDeclared,
  ...overrides,
});
const language = (id: string, name: string, overrides: Partial<TalentLanguageEntry> = {}): TalentLanguageEntry => ({
  id,
  name,
  source: "catalogue",
  language: { id: `ref-${id}`, name, active: true },
  custom_name: null,
  catalogue_match: null,
  mode: "spoken",
  level: "fluent",
  written: "fluent",
  is_first_language: false,
  position: 0,
  verification: selfDeclared,
  ...overrides,
});
const references: ReferenceOption[] = [
  { id: "l-en", slug: "english", name: "English" },
  { id: "l-ny", slug: "nyanja", name: "Nyanja", alternative_names: ["Chewa"] },
];

beforeEach(() => {
  Object.values(api).forEach((m) => m.mockReset());
});

describe("TermCombobox", () => {
  const search = vi.fn(async () => [
    { id: "s1", label: "Microsoft Excel", description: "Digital and ICT · also known as Excel" },
    { id: "s2", label: "Python", description: "Digital and ICT", disabled: true, note: "Added" },
  ]);

  it("offers catalogue matches plus an 'add as your own' option and picks with the keyboard", async () => {
    const onPick = vi.fn();
    render(<TermCombobox id="t" label="Add a skill" noun="skill" search={search} onPick={onPick} debounceMs={0} />);
    const input = screen.getByRole("combobox", { name: "Add a skill" });
    fireEvent.change(input, { target: { value: "Excel" } });

    await screen.findByRole("option", { name: /Microsoft Excel/ }); // wait for search results, not just the custom option
    const options = within(screen.getByRole("listbox")).getAllByRole("option");
    expect(options.map((o) => o.textContent)).toEqual([
      "Microsoft ExcelDigital and ICT · also known as Excel",
      "PythonDigital and ICTAdded",
      "Add “Excel” as your own skill",
    ]);
    expect(options[1]).toHaveAttribute("aria-disabled", "true");
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("2 matches"));

    fireEvent.keyDown(input, { key: "ArrowDown" });
    expect(input).toHaveAttribute("aria-activedescendant", options[0].id);
    fireEvent.keyDown(input, { key: "Enter" });
    expect(onPick).toHaveBeenCalledWith({ kind: "option", option: expect.objectContaining({ id: "s1" }) });
  });

  it("never lets a disabled option be chosen, and the custom option is always last", async () => {
    const onPick = vi.fn();
    render(<TermCombobox id="t" label="Add a skill" noun="skill" search={search} onPick={onPick} debounceMs={0} />);
    const input = screen.getByRole("combobox");
    fireEvent.change(input, { target: { value: "Chitenge printing" } });
    await screen.findByRole("option", { name: /Python/ });

    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "Enter" }); // the disabled "Python"
    expect(onPick).not.toHaveBeenCalled();

    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "Enter" });
    expect(onPick).toHaveBeenCalledWith({ kind: "custom", text: "Chitenge printing" });
  });

  it("still allows adding your own entry when search fails", async () => {
    const onPick = vi.fn();
    render(<TermCombobox id="t" label="Add a skill" noun="skill" search={() => Promise.reject(new Error("429"))} onPick={onPick} debounceMs={0} />);
    fireEvent.change(screen.getByRole("combobox"), { target: { value: "Kapenta fishing" } });
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("Search is not available right now"));
    fireEvent.click(screen.getByRole("option", { name: "Add “Kapenta fishing” as your own skill" }));
    expect(onPick).toHaveBeenCalledWith({ kind: "custom", text: "Kapenta fishing" });
  });

  it("closes on Escape and needs 2 characters before searching", async () => {
    const spy = vi.fn(async () => []);
    render(<TermCombobox id="t" label="Add a skill" noun="skill" search={spy} onPick={vi.fn()} debounceMs={0} />);
    const input = screen.getByRole("combobox");
    fireEvent.change(input, { target: { value: "a" } });
    expect(screen.queryByRole("option")).toBeNull();
    fireEvent.change(input, { target: { value: "ab" } });
    await screen.findByRole("option", { name: /as your own skill/ });
    fireEvent.keyDown(input, { key: "Escape" });
    expect(input).toHaveAttribute("aria-expanded", "false");
    expect(spy).toHaveBeenCalledTimes(1);
  });
});

describe("SkillsManager", () => {
  it("adds a skill in the user's own words with no approval step", async () => {
    api.get.mockImplementation(async (path: string) =>
      path.startsWith("/reference/skills") ? { data: [] } : { data: [skill("k1", "Chitenge printing", { proficiency: "advanced", is_top: true })] },
    );
    api.post.mockResolvedValue({});
    render(<SkillsManager initial={[]} limit={50} topLimit={5} />);
    expect(screen.getByText("No skills added yet")).toBeInTheDocument();

    fireEvent.change(screen.getByRole("combobox", { name: "Add a skill" }), { target: { value: "Chitenge printing" } });
    fireEvent.click(await screen.findByRole("option", { name: "Add “Chitenge printing” as your own skill" }));

    const form = screen.getByRole("form", { name: "Add Chitenge printing" });
    fireEvent.click(within(form).getByRole("radio", { name: /Advanced/ }));
    fireEvent.change(within(form).getByLabelText("Experience (optional)"), { target: { value: "3_5" } });
    fireEvent.click(within(form).getByRole("checkbox", { name: "Mark as a top skill" }));
    fireEvent.click(within(form).getByRole("button", { name: "Save skill" }));

    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/me/talent/skills", {
        skill_id: null,
        custom_name: "Chitenge printing",
        proficiency: "advanced",
        experience: "3_5",
        is_top: true,
      }),
    );
    const list = await screen.findByRole("list", { name: "Your skills" });
    expect(within(list).getByText("Top skill")).toBeInTheDocument();
    expect(within(list).getByText("Self-declared")).toBeInTheDocument();
    expect(screen.getByText("Chitenge printing added.")).toBeInTheDocument();
  });

  it("shows proficiency definitions, disables 'top' at the limit and removes only after confirmation", async () => {
    const tops = Array.from({ length: 5 }, (_, i) => skill(`t${i}`, `Top ${i}`, { is_top: true }));
    const other = skill("o1", "Weaving", { experience: "1_2", skill: null });
    api.get.mockResolvedValue({ data: tops });
    api.delete.mockResolvedValue(undefined);
    render(<SkillsManager initial={[...tops, other]} limit={50} topLimit={5} />);

    fireEvent.click(screen.getByRole("button", { name: "Edit Weaving" }));
    const form = screen.getByRole("form", { name: "Edit Weaving" });
    expect(within(form).getByText("I can use this on my own for everyday tasks.")).toBeInTheDocument();
    expect(within(form).getByRole("checkbox", { name: "Mark as a top skill" })).toBeDisabled();
    expect(within(form).getByText(/already have 5 top skills/)).toBeInTheDocument();
    expect(within(form).getByLabelText("Skill name")).toHaveValue("Weaving");
    fireEvent.click(within(form).getByRole("button", { name: "Cancel" }));

    fireEvent.click(screen.getByRole("button", { name: "Remove Weaving" }));
    expect(api.delete).not.toHaveBeenCalled();
    fireEvent.click(within(screen.getByRole("group", { name: "Confirm removing Weaving" })).getByRole("button", { name: "Remove" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/talent/skills/o1"));
  });

  it("keeps a retired catalogue skill on the profile and says so", () => {
    const retired = skill("r1", "Google Workspace", {
      source: "catalogue",
      custom_name: null,
      skill: { id: "s", name: "Google Workspace", category: { id: "c", name: "Digital and ICT" }, type: "technical", active: false, replaced_by: { id: "s2", name: "Computer literacy" } },
    });
    render(<SkillsManager initial={[retired]} limit={50} topLimit={5} />);
    expect(screen.getByText(/No longer in the catalogue; now listed as Computer literacy\. It stays on your profile\./)).toBeInTheDocument();
  });
});

describe("LanguagesManager", () => {
  it("finds reference languages by alternative name and adds a signed custom language", async () => {
    api.post.mockResolvedValue({});
    api.get.mockResolvedValue({ data: [language("z1", "Zambian Sign Language", { source: "custom", language: null, mode: "signed", written: "none", is_first_language: true })] });
    render(<LanguagesManager initial={[]} languages={references} limit={15} />);
    expect(screen.getByText("No languages added yet")).toBeInTheDocument();

    const input = screen.getByRole("combobox", { name: "Add a language" });
    fireEvent.change(input, { target: { value: "chewa" } });
    expect(await screen.findByRole("option", { name: /Nyanja/ })).toBeInTheDocument();

    fireEvent.change(input, { target: { value: "Zambian Sign Language" } });
    fireEvent.click(await screen.findByRole("option", { name: "Add “Zambian Sign Language” as your own language" }));
    const form = screen.getByRole("form", { name: "Add Zambian Sign Language" });
    fireEvent.click(within(form).getByRole("radio", { name: /Signed/ }));
    expect(within(form).getByRole("group", { name: "How well do you sign and understand it?" })).toBeInTheDocument();
    fireEvent.click(within(within(form).getByRole("group", { name: "How well do you sign and understand it?" })).getByRole("radio", { name: /Fluent/ }));
    fireEvent.click(within(within(form).getByRole("group", { name: "How well do you read and write it?" })).getByRole("radio", { name: /None/ }));
    fireEvent.click(within(form).getByRole("checkbox", { name: /first language/ }));
    fireEvent.click(within(form).getByRole("button", { name: "Save language" }));

    await waitFor(() =>
      expect(api.post).toHaveBeenCalledWith("/me/talent/languages", {
        language_id: null,
        custom_name: "Zambian Sign Language",
        mode: "signed",
        level: "fluent",
        written: "none",
        is_first_language: true,
      }),
    );
    expect(await screen.findByText("Fluent signing · Written: none")).toBeInTheDocument();
    expect(screen.getByText("First language")).toBeInTheDocument();
  });

  it("marks languages already added and reorders with the exact set", async () => {
    const en = language("a", "English");
    const ny = language("b", "Nyanja", { language: { id: "l-ny", name: "Nyanja", active: true } });
    api.put.mockResolvedValue({ data: [ny, en] });
    render(<LanguagesManager initial={[en, ny]} languages={references} limit={15} />);

    fireEvent.change(screen.getByRole("combobox"), { target: { value: "nya" } });
    expect(await screen.findByRole("option", { name: /Nyanja/ })).toHaveAttribute("aria-disabled", "true");

    fireEvent.click(screen.getByRole("button", { name: "Move up: Nyanja" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/languages/order", { ids: ["b", "a"] }));
  });

  it("describes levels in plain words", () => {
    expect(describeLanguage({ mode: "spoken", level: "intermediate", written: "basic" })).toBe("Intermediate speaking · Written: basic");
  });
});
