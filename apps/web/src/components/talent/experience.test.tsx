import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ExperienceRecord } from "@/lib/auth/types";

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
const { ExperienceManager, experienceTypes } = await import("./experience-manager");
const { profileSections } = await import("./profile-sections");

const exp = (id: string, title: string, overrides: Partial<ExperienceRecord> = {}): ExperienceRecord => ({
  id,
  type: "internship",
  title,
  organisation: "Zambia Statistics Agency",
  location: null,
  start_date: "2022-01",
  end_date: "2022-06",
  is_current: false,
  description: null,
  position: 0,
  verification: { status: "self_declared", label: "Self-declared" },
  ...overrides,
});

describe("ExperienceManager (Stage 5.1, D-084)", () => {
  beforeEach(() => {
    Object.values(api).forEach((fn) => fn.mockReset());
  });

  it("offers all nine types, including informal work", () => {
    expect(experienceTypes.map((t) => t.value)).toEqual([
      "employment", "internship", "attachment", "volunteering", "freelancing", "entrepreneurship", "leadership", "community", "informal",
    ]);
    render(<ExperienceManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add experience" }));
    const options = within(screen.getByLabelText("Type of experience")).getAllByRole("option");
    expect(options.slice(1).map((o) => o.textContent)).toContain("Informal work");
    expect(options).toHaveLength(10); // placeholder + nine types
  });

  it("shows an empty state and neutral self-declared wording", () => {
    const { container } = render(<ExperienceManager initial={[]} limit={30} />);
    expect(screen.getByText("No experience added yet")).toBeInTheDocument();
    expect(screen.getByText(/shown as self-declared/)).toBeInTheDocument();
    expect(container.textContent).not.toMatch(/IAZ|verified/i);
  });

  it("marks each record self-declared and shows current roles as present", () => {
    render(<ExperienceManager initial={[exp("a", "Tailor", { type: "informal", is_current: true, end_date: null }), exp("b", "Intern")]} limit={30} />);
    expect(screen.getAllByText("Self-declared")).toHaveLength(2);
    expect(screen.getByText(/Informal work · Jan 2022 – present/)).toBeInTheDocument();
    expect(screen.getByText(/Internship · Jan 2022 – Jun 2022/)).toBeInTheDocument();
  });

  it("relabels the end date for a current role and sends is_current", async () => {
    api.post.mockResolvedValue({ data: exp("n", "Tailor") });
    api.get.mockResolvedValue({ data: [exp("n", "Tailor")] });
    render(<ExperienceManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add experience" }));
    expect(screen.getByLabelText("End month")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("checkbox", { name: "I currently do this" }));
    expect(screen.getByLabelText("Expected end (optional)")).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText("Type of experience"), { target: { value: "informal" } });
    fireEvent.change(screen.getByLabelText(/Role or activity/), { target: { value: "Tailor" } });
    fireEvent.change(screen.getByLabelText(/Organisation or business/), { target: { value: "Self-employed" } });
    fireEvent.click(screen.getByRole("button", { name: "Save experience" }));

    await waitFor(() => expect(api.post).toHaveBeenCalled());
    expect(api.post.mock.calls[0]).toEqual([
      "/me/talent/experiences",
      expect.objectContaining({ type: "informal", title: "Tailor", organisation: "Self-employed", is_current: true, end_date: null }),
    ]);
    expect(await screen.findByText("Experience added.")).toBeInTheDocument();
  });

  it("shows field errors from the API", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { end_date: ["The end date cannot be in the future unless this is your current role."] }));
    render(<ExperienceManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add experience" }));
    fireEvent.click(screen.getByRole("button", { name: "Save experience" }));
    expect(await screen.findByText("The end date cannot be in the future unless this is your current role.")).toBeInTheDocument();
    expect(screen.getByText("Please correct the highlighted fields.")).toBeInTheDocument();
  });

  it("limits the description to 1,000 characters", () => {
    render(<ExperienceManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add experience" }));
    expect(screen.getByLabelText(/What you did/)).toHaveAttribute("maxLength", "1000");
    expect(screen.getByText("0 of 1000 characters")).toBeInTheDocument();
  });

  it("reorders with the exact set of ids", async () => {
    api.put.mockResolvedValue({ data: [exp("b", "Second"), exp("a", "First")] });
    render(<ExperienceManager initial={[exp("a", "First"), exp("b", "Second")]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Move down: First, Zambia Statistics Agency" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/experiences/order", { ids: ["b", "a"] }));
    const items = within(screen.getByRole("list", { name: "Your experience" })).getAllByRole("listitem");
    expect(items[0]).toHaveTextContent("Second");
  });

  it("disables adding at the limit", () => {
    render(<ExperienceManager initial={[exp("a", "First")]} limit={1} />);
    expect(screen.getByRole("button", { name: "Add experience" })).toBeDisabled();
    expect(screen.getByText("You have reached the limit of 1 experience records.")).toBeInTheDocument();
  });

  it("opens the Experience tab", () => {
    expect(profileSections.find((s) => s.label === "Experience")?.available).toBe(true);
  });
});
