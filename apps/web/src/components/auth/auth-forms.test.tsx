import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { sessionUser } from "@/test/fixtures";
import { navigation } from "../../../vitest.setup";

const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...args: unknown[]) => post(...args), put: vi.fn(), patch: vi.fn(), get: vi.fn() },
}));

const { ApiError } = await import("@/lib/api-client");
const { LoginForm } = await import("./login-form");
const { RegisterForm, accountTypes, approvalRoles } = await import("./register-form");
const { LogoutButton } = await import("./verification");

function fill(label: string, value: string) {
  fireEvent.change(screen.getByLabelText(label), { target: { value } });
}

function rejectWith(error: unknown) {
  post.mockImplementation(() => Promise.reject(error));
}

describe("LoginForm", () => {
  beforeEach(() => {
    post.mockReset();
  });

  it("logs in and goes to the user's workspace", async () => {
    post.mockResolvedValue({ user: sessionUser({ active_workspace: "talent" }) });
    render(<LoginForm />);

    fill("Email address", "chanda@example.org");
    fill("Password", "correct horse battery");
    fireEvent.click(screen.getByRole("button", { name: "Log in" }));

    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/app/talent"));
    expect(post).toHaveBeenCalledWith("/auth/login", {
      email: "chanda@example.org",
      password: "correct horse battery",
      remember: false,
    });
  });

  it("honours a safe ?next= but ignores an external one", async () => {
    post.mockResolvedValue({ user: sessionUser() });

    navigation.search = "next=%2Fapp%2Faccount";
    const { unmount } = render(<LoginForm />);
    fireEvent.click(screen.getByRole("button", { name: "Log in" }));
    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/app/account"));
    unmount();

    navigation.router.replace.mockReset();
    navigation.search = "next=https%3A%2F%2Fevil.example";
    render(<LoginForm />);
    fireEvent.click(screen.getByRole("button", { name: "Log in" }));
    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/app/talent"));
  });

  it("sends unverified users to confirm their email", async () => {
    post.mockResolvedValue({ user: sessionUser({ email_verified: false }) });
    render(<LoginForm />);
    fireEvent.click(screen.getByRole("button", { name: "Log in" }));
    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/verify-email"));
  });

  it("shows the API's error without navigating", async () => {
    rejectWith(new ApiError(422, "Invalid", { email: ["These credentials do not match our records."] }));
    render(<LoginForm />);
    fireEvent.click(screen.getByRole("button", { name: "Log in" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("These credentials do not match our records.");
    expect(navigation.router.replace).not.toHaveBeenCalled();
  });

  it("explains a suspension redirect", () => {
    navigation.search = "reason=suspended";
    render(<LoginForm />);
    expect(screen.getByRole("status")).toHaveTextContent(/suspended/);
  });
});

describe("RegisterForm", () => {
  beforeEach(() => {
    post.mockReset();
  });

  it("grants only Youth and Client immediately; Employer, Mentor, Training Partner are applications", () => {
    render(<RegisterForm />);
    const immediate = screen.getAllByRole("checkbox").filter((b) => (b as HTMLInputElement).name === "account_types") as HTMLInputElement[];
    const requested = screen.getAllByRole("checkbox").filter((b) => (b as HTMLInputElement).name === "requested_roles") as HTMLInputElement[];

    expect(immediate.map((b) => b.value)).toEqual(["youth", "client"]);
    expect(immediate.filter((b) => b.checked).map((b) => b.value)).toEqual(["youth"]);
    expect(requested.map((b) => b.value)).toEqual(["employer", "mentor", "training_partner"]);
    expect(requested.some((b) => b.checked)).toBe(false);
    expect(screen.getByText(/The YTP team reviews these applications/)).toBeInTheDocument();
    expect([...accountTypes, ...approvalRoles].map((t) => t.slug)).not.toContain("iaz_admin");
  });

  it("sends immediate types and applications separately, then goes to email confirmation", async () => {
    post.mockResolvedValue({ user: sessionUser({ email_verified: false }) });
    render(<RegisterForm />);
    fill("First name", "Chanda");
    fill("Last name", "Mwale");
    fill("Email address", "chanda@example.org");
    fill("Password", "correct horse battery");
    fill("Confirm password", "correct horse battery");
    fireEvent.click(screen.getByLabelText(/^Client/));
    fireEvent.click(screen.getByLabelText(/^Mentor/));
    fireEvent.click(screen.getByRole("button", { name: "Create account" }));

    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/verify-email"));
    expect(post.mock.calls[0][1]).toMatchObject({
      account_types: ["youth", "client"],
      requested_roles: ["mentor"],
      email: "chanda@example.org",
    });
  });

  it("shows field errors from the API next to each field", async () => {
    rejectWith(
      new ApiError(422, "Invalid", { email: ["The email has already been taken."], "account_types.0": ["That account type cannot be chosen at registration."] }),
    );
    render(<RegisterForm />);
    fireEvent.click(screen.getByRole("button", { name: "Create account" }));

    expect(await screen.findByText("The email has already been taken.")).toBeInTheDocument();
    expect(screen.getByText("That account type cannot be chosen at registration.")).toBeInTheDocument();
    expect(screen.getByLabelText("Email address")).toHaveAttribute("aria-invalid", "true");
  });
});

describe("LogoutButton", () => {
  beforeEach(() => post.mockReset());

  it("signs out, goes to the login page and is usable again if the page comes back", async () => {
    let finish: (value: unknown) => void = () => {};
    const pending = new Promise((resolve) => {
      finish = resolve;
    });
    post.mockReturnValueOnce(pending);
    render(<LogoutButton />);
    fireEvent.click(screen.getByRole("button", { name: "Log out" }));
    expect(screen.getByRole("button", { name: "Logging out…" })).toBeDisabled();

    finish({});
    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/login"));
    expect(post).toHaveBeenCalledWith("/auth/logout");
    // Next.js may restore this header after the next sign-in: it must not stay disabled.
    expect(await screen.findByRole("button", { name: "Log out" })).toBeEnabled();
  });

  it("still leaves the app when the sign-out request fails", async () => {
    post.mockRejectedValueOnce(new Error("offline"));
    render(<LogoutButton />);
    fireEvent.click(screen.getByRole("button", { name: "Log out" }));
    await waitFor(() => expect(navigation.router.replace).toHaveBeenCalledWith("/login"));
    expect(await screen.findByRole("button", { name: "Log out" })).toBeEnabled();
  });
});
