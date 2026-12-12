import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { MessageThread } from "@/lib/mentorship";

const get = vi.fn();
const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
}));

const { MentorshipMessages } = await import("./mentorship-messages");
const { AnnouncementList } = await import("./programme-delivery");

const soon = () => new Date(Date.now() + 4 * 60_000).toISOString();

const thread = (over: Partial<MessageThread> = {}): MessageThread => ({
  mentorship_id: "m1",
  can_write: true,
  max_length: 2000,
  withdraw_minutes: 5,
  messages: [
    { id: "a", from_you: false, sender: "Grace Banda", body: "Welcome!", withdrawn: false, sent_at: "2027-03-01T08:00:00Z", withdraw_until: null },
    { id: "b", from_you: true, sender: "You", body: null, withdrawn: true, sent_at: "2027-03-01T08:01:00Z", withdraw_until: null },
  ],
  ...over,
});

beforeEach(() => {
  get.mockReset();
  post.mockReset();
});

describe("M7.8b: mentorship messages", () => {
  it("shows the conversation, sends a message with the online-only warning and withdraws it", async () => {
    render(<MentorshipMessages initial={thread()} other="Grace Banda" timeZone="Africa/Lusaka" />);
    const list = screen.getByRole("list", { name: "Conversation" });
    expect(within(list).getByText("Welcome!")).toBeVisible();
    expect(within(list).getByText("Message withdrawn")).toBeVisible();
    expect(get).not.toHaveBeenCalled();

    const sent = thread();
    sent.messages.push({ id: "c", from_you: true, sender: "You", body: "Call me on 0977 123 456", withdrawn: false, sent_at: "2027-03-01T08:02:00Z", withdraw_until: soon() });
    post.mockResolvedValueOnce({ data: sent, online_only_warning: "YTP mentorship is online only." });
    fireEvent.change(screen.getByRole("textbox", { name: "Your message to Grace Banda" }), { target: { value: "Call me on 0977 123 456" } });
    fireEvent.click(screen.getByRole("button", { name: "Send message" }));
    expect(await screen.findByText("YTP mentorship is online only.")).toBeVisible();
    expect(post).toHaveBeenCalledWith("/mentorship/mentorships/m1/messages", { body: "Call me on 0977 123 456" });
    expect(screen.getByRole("textbox", { name: "Your message to Grace Banda" })).toHaveValue("");

    post.mockResolvedValueOnce({ data: thread() });
    fireEvent.click(screen.getByRole("button", { name: "Withdraw message" }));
    expect(await screen.findByText(/Message withdrawn\. The other person/)).toBeVisible();
    expect(post).toHaveBeenLastCalledWith("/mentorship/messages/c/withdraw");
    expect(screen.queryByRole("button", { name: "Withdraw message" })).toBeNull();
  });

  it("is read only after the end, and checks for new messages only when asked", async () => {
    get.mockResolvedValue({ data: thread({ can_write: false }) });
    render(<MentorshipMessages initial={thread({ can_write: false })} other="Grace Banda" timeZone="Africa/Lusaka" />);
    expect(screen.queryByRole("form", { name: "Send a message" })).toBeNull();
    expect(screen.getByText(/You can read the messages but not send new ones/)).toBeVisible();
    fireEvent.click(screen.getByRole("button", { name: "Check for new messages" }));
    await vi.waitFor(() => expect(get).toHaveBeenCalledWith("/mentorship/mentorships/m1/messages"));
  });
});

describe("M7.8b: programme announcements", () => {
  it("shows the organisation to participants and the audience and author to staff", () => {
    const item = { id: "x", body: "First session next week.", posted_at: "2027-03-01T08:00:00Z", audience: "both" as const, author: "Mary Phiri" };
    const { rerender } = render(<AnnouncementList items={[{ id: item.id, body: item.body, posted_at: item.posted_at }]} empty="None" from="Kabwe Mentors" />);
    expect(screen.getByText(/from Kabwe Mentors/)).toBeVisible();
    expect(screen.queryByText(/Mary Phiri/)).toBeNull();
    rerender(<AnnouncementList items={[item]} empty="None" staff />);
    expect(screen.getByText(/to participants and mentors · by Mary Phiri/)).toBeVisible();
    rerender(<AnnouncementList items={[]} empty="No announcements yet." />);
    expect(screen.getByText("No announcements yet.")).toBeVisible();
  });
});
