import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { ProjectRecord } from "@/lib/auth/types";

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
const { ProjectsManager, projectTypes } = await import("./projects-manager");
const { ExternalLink } = await import("./record-parts");
const { displayHost } = await import("@/lib/talent-labels");
const { profileSections } = await import("./profile-sections");

const proj = (id: string, title: string, overrides: Partial<ProjectRecord> = {}): ProjectRecord => ({
  id,
  type: "academic",
  title,
  role: null,
  description: null,
  start_date: null,
  end_date: null,
  url: null,
  position: 0,
  ...overrides,
});

describe("ExternalLink (D-084)", () => {
  it("opens https links in a new tab with noopener noreferrer nofollow", () => {
    render(<ExternalLink href="https://example.org/p">example.org</ExternalLink>);
    const link = screen.getByRole("link", { name: /example.org/ });
    expect(link).toHaveAttribute("href", "https://example.org/p");
    expect(link).toHaveAttribute("target", "_blank");
    expect(link).toHaveAttribute("rel", "noopener noreferrer nofollow");
    expect(link).toHaveAccessibleName("example.org (opens in a new tab)");
  });

  it("never makes anything other than https clickable", () => {
    for (const href of ["javascript:alert(1)", "http://example.org", "data:text/html,x", "//example.org", "https://bad host"]) {
      const { unmount } = render(<ExternalLink href={href}>unsafe</ExternalLink>);
      expect(screen.queryByRole("link")).toBeNull();
      expect(screen.getByText("unsafe")).toBeInTheDocument();
      unmount();
    }
  });

  it("shows the host name", () => {
    expect(displayHost("https://github.com/someone/repo")).toBe("github.com");
    expect(displayHost("not a url")).toBe("not a url");
  });
});

describe("ProjectsManager (Stage 5.2, D-084)", () => {
  beforeEach(() => {
    Object.values(api).forEach((fn) => fn.mockReset());
  });

  it("offers the five project types", () => {
    expect(projectTypes.map((t) => t.value)).toEqual(["academic", "practical", "research", "achievement", "other"]);
  });

  it("shows an empty state", () => {
    render(<ProjectsManager initial={[]} limit={30} />);
    expect(screen.getByText("No projects added yet")).toBeInTheDocument();
  });

  it("renders project links safely and ongoing dates", () => {
    render(
      <ProjectsManager
        initial={[proj("a", "Water point app", { url: "https://example.org/water", role: "Lead", start_date: "2023-02" })]}
        limit={30}
      />,
    );
    const link = screen.getByRole("link", { name: "Open Water point app on example.org (opens in a new tab)" });
    expect(link).toHaveAttribute("rel", "noopener noreferrer nofollow");
    expect(link).toHaveAttribute("target", "_blank");
    expect(screen.getByText("Academic project · Lead · Feb 2023 – ongoing")).toBeInTheDocument();
  });

  it("saves with the API field names and shows URL errors", async () => {
    api.post.mockRejectedValue(new ApiError(422, "Invalid", { url: ["Enter a full web address starting with https://"] }));
    render(<ProjectsManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add project" }));
    fireEvent.change(screen.getByLabelText("Type"), { target: { value: "practical" } });
    fireEvent.change(screen.getByLabelText("Title"), { target: { value: "Solar dryer" } });
    fireEvent.change(screen.getByLabelText(/Web address/), { target: { value: "http://example.org" } });
    fireEvent.click(screen.getByRole("button", { name: "Save project" }));

    await waitFor(() => expect(api.post).toHaveBeenCalled());
    expect(api.post.mock.calls[0]).toEqual([
      "/me/talent/projects",
      { type: "practical", title: "Solar dryer", role: null, description: null, start_date: null, end_date: null, url: "http://example.org" },
    ]);
    expect(await screen.findByText("Enter a full web address starting with https://")).toBeInTheDocument();
  });

  it("limits the description to 1,000 characters", () => {
    render(<ProjectsManager initial={[]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Add project" }));
    expect(screen.getByLabelText(/Description/)).toHaveAttribute("maxLength", "1000");
  });

  it("reorders with the exact set of ids", async () => {
    api.put.mockResolvedValue({ data: [proj("b", "Second"), proj("a", "First")] });
    render(<ProjectsManager initial={[proj("a", "First"), proj("b", "Second")]} limit={30} />);
    fireEvent.click(screen.getByRole("button", { name: "Move down: First" }));
    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/projects/order", { ids: ["b", "a"] }));
    expect(within(screen.getByRole("list", { name: "Your projects" })).getAllByRole("listitem")[0]).toHaveTextContent("Second");
  });

  it("opens the Projects tab", () => {
    expect(profileSections.find((s) => s.label === "Projects")?.available).toBe(true);
  });
});
