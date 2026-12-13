import { fireEvent, render, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const post = vi.fn();
const get = vi.fn();
const put = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), get: (...a: unknown[]) => get(...a), put: (...a: unknown[]) => put(...a) },
}));

const { CheckinCards, FeedbackSummaryCard, MentorshipFeedbackPanel, MonitoringSettingsForm } = await import("./mentorship-monitoring");

beforeEach(() => {
  post.mockReset();
  get.mockReset();
  put.mockReset();
});

describe("M7.9b: feedback, check-ins and settings", () => {
  it("sends private session feedback and says the other person will not see it", async () => {
    post.mockResolvedValue({ data: { saved: true } });
    get.mockResolvedValue({ data: { sessions: [], end: false } });
    render(
      <MentorshipFeedbackPanel mentorshipId="m-1" other="Jane Phiri" initial={{ sessions: [{ id: "s-1", title: "First session", starts_at: "2026-12-10T10:00:00Z" }], end: false }} />,
    );
    fireEvent.click(screen.getByRole("button", { name: "Give feedback on First session" }));
    for (const score of ["Useful", "Respectful", "Relevant to my goals", "Reliable (on time, kept promises)"]) {
      fireEvent.click(screen.getByRole("radio", { name: `4 for ${score}` }));
    }
    fireEvent.change(screen.getByRole("textbox", { name: "Anything else (optional)" }), { target: { value: "Helpful" } });
    fireEvent.click(screen.getByRole("button", { name: "Send feedback" }));
    expect(await screen.findByText("Thank you. Your feedback is private: Jane Phiri will not see it.")).toBeVisible();
    expect(post).toHaveBeenCalledWith("/mentorship/sessions/s-1/feedback", { useful: 4, respectful: 4, relevant: 4, reliable: 4, comment: "Helpful" });
  });

  it("shows the summary only once enough mentees answered", () => {
    const { rerender } = render(<FeedbackSummaryCard summary={{ shown: false, needs: { answers: 5, people: 3 }, answers: null, averages: null }} />);
    expect(screen.getByText(/at least 5 answers from 3 different mentees/)).toBeVisible();
    rerender(
      <FeedbackSummaryCard summary={{ shown: true, needs: { answers: 5, people: 3 }, answers: 6, averages: { useful: 4.2, respectful: 4.8, relevant: 3.9, reliable: 4 } }} />,
    );
    expect(screen.getByText("4.8")).toBeVisible();
    expect(screen.getByText("From 6 answers.")).toBeVisible();
  });

  it("answers or skips a check-in", async () => {
    post.mockResolvedValue({ data: { answered: true } });
    render(<CheckinCards initial={[{ id: "c-1", mentorship_id: "m-1", mentor: "Jane Phiri", due_at: "2026-12-10T10:00:00Z" }]} />);
    fireEvent.click(screen.getByRole("radio", { name: "Not going well" }));
    fireEvent.click(screen.getByRole("button", { name: "Send answer" }));
    expect(await screen.findByText("Thank you. Only the YTP team reads your answer.")).toBeVisible();
    expect(post).toHaveBeenCalledWith("/mentorship/check-ins/c-1", { answer: "not_well", comment: null });
    expect(screen.queryByRole("form", { name: /Check-in about/ })).toBeNull();
  });

  it("saves monitoring thresholds", async () => {
    put.mockResolvedValue({ data: { nudge_days: 14, flag_days: 45, checkin_days: 28 } });
    render(<MonitoringSettingsForm initial={{ nudge_days: 21, flag_days: 45, checkin_days: 28 }} />);
    fireEvent.change(screen.getByRole("spinbutton", { name: "Nudge after (days without activity)" }), { target: { value: "14" } });
    fireEvent.click(screen.getByRole("button", { name: "Save settings" }));
    expect(await screen.findByText(/Settings saved/)).toBeVisible();
    expect(put).toHaveBeenCalledWith("/admin/mentorship/settings", { nudge_days: 14, flag_days: 45, checkin_days: 28 });
  });
});
