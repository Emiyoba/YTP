import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { RoleRequest } from "@/lib/auth/types";
import { navigation } from "../../../vitest.setup";

const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), put: vi.fn(), patch: vi.fn(), get: vi.fn() },
}));

const { ApiError } = await import("@/lib/api-client");
const { MyRoleRequests, RoleRequestReview } = await import("./role-requests");

const pendingMentor: RoleRequest = {
  id: "22222222-2222-2222-2222-222222222222",
  role: { slug: "mentor", name: "Mentor" },
  status: "pending",
  message: "Ten years in software engineering.",
  review_note: null,
  reviewed_at: null,
  created_at: "2026-11-28T00:00:00Z",
  user: { id: "u1", full_name: "Chanda Mwale", email: "chanda@example.org", email_verified: true },
};

describe("MyRoleRequests", () => {
  beforeEach(() => {
    post.mockReset();
  });

  it("shows each application's status and never presents a pending one as access", () => {
    render(
      <MyRoleRequests
        requests={[pendingMentor, { ...pendingMentor, id: "x", role: { slug: "employer", name: "Employer" }, status: "rejected", review_note: "Not verified" }]}
        requestable={[{ slug: "training_partner", name: "Training Partner", description: "Offer training" }]}
      />,
    );
    expect(screen.getByText("Waiting for YTP review")).toBeInTheDocument();
    expect(screen.getByText("Not approved")).toBeInTheDocument();
    expect(screen.getByText("YTP note: Not verified")).toBeInTheDocument();
    expect(screen.getByText(/Until then you have no access to them/)).toBeInTheDocument();
  });

  it("applies for a role through the API", async () => {
    post.mockResolvedValue({});
    render(<MyRoleRequests requests={[]} requestable={[{ slug: "employer", name: "Employer", description: "Post jobs" }]} />);

    fireEvent.change(screen.getByLabelText(/Tell the YTP team/), { target: { value: "We are an NGO." } });
    fireEvent.click(screen.getByRole("button", { name: "Send application" }));

    await waitFor(() => expect(post).toHaveBeenCalledWith("/me/role-requests", { role: "employer", message: "We are an NGO." }));
    expect(await screen.findByText(/Application sent/)).toBeInTheDocument();
    expect(navigation.router.refresh).toHaveBeenCalled();
  });

  it("says so when nothing else can be requested", () => {
    render(<MyRoleRequests requests={[]} requestable={[]} />);
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
    expect(screen.getByText(/no other roles you can apply for/)).toBeInTheDocument();
  });
});

describe("RoleRequestReview", () => {
  beforeEach(() => {
    post.mockReset();
  });

  it("approves with an optional note", async () => {
    post.mockResolvedValue({});
    render(<RoleRequestReview request={pendingMentor} />);
    expect(screen.getByText("Ten years in software engineering.")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Approve" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith(`/admin/role-requests/${pendingMentor.id}/approve`, { note: null }));
  });

  it("rejects with the note and shows the API's validation message", async () => {
    post.mockImplementation(() => Promise.reject(new ApiError(422, "Invalid", { note: ["The note field is required."] })));
    render(<RoleRequestReview request={pendingMentor} />);

    fireEvent.click(screen.getByRole("button", { name: "Reject" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith(`/admin/role-requests/${pendingMentor.id}/reject`, { note: null }));
    expect(await screen.findByRole("alert")).toHaveTextContent("The note field is required.");
  });

  it("offers no decision buttons once a request has been reviewed", () => {
    render(<RoleRequestReview request={{ ...pendingMentor, status: "approved" }} />);
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
    expect(screen.getByText("Approved")).toBeInTheDocument();
  });
});
