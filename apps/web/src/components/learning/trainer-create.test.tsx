import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), get: vi.fn(), put: vi.fn() },
}));

const { TrainerProvider } = await import("./trainer-provider");

describe("trainer provider record: creating (M8.2)", () => {
  it("keeps the confirmation after the create form gives way to the change form", async () => {
    post.mockResolvedValue({
      data: { id: "p1", kind: "trainer", public_name: "Mwila Phiri Training", about: null, status: "approved", reason: null, decided_at: null, created_at: "", updated_at: "" },
    });
    render(<TrainerProvider initial={null} />);
    fireEvent.change(screen.getByRole("textbox", { name: "Name shown to learners" }), { target: { value: "Mwila Phiri Training" } });
    fireEvent.click(screen.getByRole("button", { name: "Create my provider record" }));
    expect(await screen.findByText("Your provider record is active.")).toBeInTheDocument();
    expect(screen.getByRole("form", { name: "Change your provider record" })).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith("/learning/provider", { public_name: "Mwila Phiri Training", about: null });
  });
});
