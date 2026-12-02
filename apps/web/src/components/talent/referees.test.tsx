import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { RefereeRecord } from "@/lib/auth/types";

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
const { RefereesManager } = await import("./referees-manager");

const referee = (id: string, name: string): RefereeRecord => ({
  id,
  full_name: name,
  job_title: "Head of IT",
  organisation: "ZESCO",
  relationship: "Supervisor",
  phone: "+260 97 7654321",
  email: null,
  permission_confirmed_at: "2026-12-02T10:00:00Z",
  position: 0,
});

describe("RefereesManager (M2 Stage 7.6, D-096)", () => {
  beforeEach(() => Object.values(api).forEach((fn) => fn.mockReset()));

  it("adds a referee only with the permission tick and shows the server's reasons", async () => {
    api.post.mockRejectedValueOnce(
      new ApiError(422, "Invalid", {
        permission: ["Confirm that this person agreed to be your referee and to their details being shared."],
        phone: ["Add a phone number or an email address for this referee."],
      }),
    );
    api.post.mockResolvedValueOnce({ data: referee("r1", "Mrs Mutale Banda") });
    render(<RefereesManager initial={[]} limit={5} />);
    expect(screen.getByText("No referees added")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Add referee" }));
    fireEvent.change(screen.getByLabelText("Full name"), { target: { value: "Mrs Mutale Banda" } });
    fireEvent.click(screen.getByRole("button", { name: "Save referee" }));
    expect(await screen.findByText("Confirm that this person agreed to be your referee and to their details being shared.")).toBeInTheDocument();
    expect(screen.getByText("Add a phone number or an email address for this referee.")).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText("Phone number"), { target: { value: "+260 97 7654321" } });
    fireEvent.click(screen.getByRole("checkbox", { name: /agreed to be my referee/ }));
    fireEvent.click(screen.getByRole("button", { name: "Save referee" }));
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith("/me/talent/referees", expect.objectContaining({ full_name: "Mrs Mutale Banda", phone: "+260 97 7654321", email: null, permission: true })));
    expect(within(await screen.findByRole("list", { name: "Your referees" })).getByText("Mrs Mutale Banda")).toBeInTheDocument();
  });

  it("asks for permission again when editing and stops at the limit", () => {
    render(<RefereesManager initial={[1, 2, 3, 4, 5].map((n) => referee(`r${n}`, `Referee ${n}`))} limit={5} />);
    expect(screen.getByRole("button", { name: "Add referee" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Edit Referee 1" }));
    expect(screen.getByRole("checkbox", { name: /agreed to be my referee/ })).not.toBeChecked();
  });
});
