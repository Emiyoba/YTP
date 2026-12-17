import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { AuthoringOptions, Course, CourseItem } from "@/lib/courses";
import { quizRules } from "@/lib/courses";
import { quizStanding, type Enrolment, type QuizAttempt, type QuizState } from "@/lib/enrolments";

const put = vi.fn();
const post = vi.fn();
const del = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { put: (...a: unknown[]) => put(...a), post: (...a: unknown[]) => post(...a), delete: (...a: unknown[]) => del(...a), get: vi.fn() },
  describeError: (e: unknown) => (e instanceof Error ? e.message : "Something went wrong."),
}));
vi.mock("next/navigation", () => ({ usePathname: () => "/app/learning", useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));
const goTo = vi.fn();
vi.mock("@/lib/navigation", () => ({ goTo: (u: string) => goTo(u) }));

const { CourseEditor } = await import("./course-editor");
const { ItemView } = await import("./course-preview");
const { LearningView } = await import("./learning-view");
const { QuizTaking } = await import("./quiz-taking");
const { CourseLearners } = await import("./course-learners");

const options: AuthoringOptions = {
  categories: [],
  video_hosts: [{ id: "h1", name: "YouTube" }],
  languages: [{ code: "en", name: "English" }],
  levels: ["beginner"],
  issues: ["record", "none"],
  access: ["open"],
  limits: { modules: 20, lessons: 20, items: 30, files: 100, questions: 50, options: 8 },
};

const quizItem = (keys: boolean): CourseItem => ({
  id: "q1",
  position: 1,
  kind: "quiz",
  title: "Check your understanding",
  required: true,
  body: null,
  file: null,
  url: null,
  source_url: null,
  video_host: null,
  summary: null,
  quiz: {
    pass_mark: 70,
    max_attempts: 2,
    is_final: true,
    questions: [
      {
        id: "qq1",
        position: 1,
        kind: "one",
        text: "Which book records cash?",
        ...(keys ? { explanation: "The cash book." } : {}),
        options: [
          { id: "o1", text: "Cash book", ...(keys ? { is_correct: true } : {}) },
          { id: "o2", text: "Diary", ...(keys ? { is_correct: false } : {}) },
        ],
      },
      {
        id: "qq2",
        position: 2,
        kind: "true_false",
        text: "Profit is sales minus costs.",
        options: [
          { id: "o3", text: "True", ...(keys ? { is_correct: true } : {}) },
          { id: "o4", text: "False", ...(keys ? { is_correct: false } : {}) },
        ],
      },
    ],
  },
});

function course(): Course {
  return {
    id: "k1",
    slug: "bookkeeping-abc123",
    status: "active",
    access: "write",
    title: "Bookkeeping basics",
    version_status: "draft",
    provider: { id: "p1", kind: "trainer", public_name: "Mwila Phiri Training", organisation_id: null, status: "approved" },
    modules: [{ id: "m1", position: 1, title: "Getting started", summary: null, lessons: [{ id: "l1", position: 1, title: "Why keep books", summary: null, items: [quizItem(true)] }] }],
    updated_at: "2026-12-17T10:00:00Z",
    published_version_no: null,
    learners: 0,
    read_only_reason: null,
    editable: true,
    readiness: [],
    can: { submit: true, withdraw: false, start_version: false, unpublish: false, republish: false, delete: true },
    published: null,
    version: {
      id: "v1",
      version_no: 1,
      status: "draft",
      revision: 3,
      submitted_at: null,
      decided_at: null,
      published_at: null,
      title: "Bookkeeping basics",
      summary: null,
      objectives: [],
      category_id: null,
      category: null,
      level: null,
      language: "en",
      language_other: null,
      estimated_hours: null,
      prerequisites: null,
      issues: "none",
      access: "open",
      image: null,
      rights: { confirmed: false, confirmed_at: null, third_party_material: null },
    },
    instructors: [],
    is_organisation: false,
  } as unknown as Course;
}

const state = (over: Partial<QuizState> = {}): QuizState => ({
  pass_mark: 70,
  max_attempts: 2,
  is_final: true,
  questions: 2,
  attempts_used: 0,
  best_score: null,
  passed: false,
  out_of_attempts: false,
  open_attempt_id: null,
  last_attempt_id: null,
  ...over,
});

const enrolment = (quiz: QuizState): Enrolment => ({
  id: "e1",
  status: "active",
  access: "full",
  course: { slug: "bookkeeping-abc123", title: "Bookkeeping basics", provider: "Mwila Phiri Training" },
  version_no: 1,
  newer_version_no: null,
  progress: { done: 0, required: 1, percent: 0 },
  continue_item_id: "q1",
  enrolled_at: "2026-12-17T10:00:00Z",
  completed_at: null,
  withdrawn_at: null,
  access_ends_at: null,
  last_activity_at: null,
  certificate: null,
  can_get: null,
  done_item_ids: quiz.passed ? ["q1"] : [],
  default_name: "Chanda Mwale",
  version: { title: "Bookkeeping basics", summary: null, objectives: [], category: null, level: null, language: "en", language_other: null, estimated_hours: null, prerequisites: null },
  modules: [{ id: "m1", title: "Getting started", summary: null, lessons: [{ id: "l1", title: "Why keep books", summary: null, items: [{ id: "q1", kind: "quiz", title: "Check your understanding", required: true, quiz }] }] }],
});

const attempt = (over: Partial<QuizAttempt> = {}): QuizAttempt => ({
  id: "a1",
  attempt_no: 1,
  status: "started",
  started_at: "2026-12-17T10:00:00Z",
  submitted_at: null,
  score: null,
  passed: null,
  quiz: { ...state({ open_attempt_id: "a1" }), item_id: "q1", title: "Check your understanding" },
  reveal: false,
  questions: [
    { id: "qq1", number: 1, kind: "one", text: "Which book records cash?", options: [{ id: "o2", text: "Diary" }, { id: "o1", text: "Cash book" }], chosen: [] },
    { id: "qq3", number: 2, kind: "several", text: "Which are costs?", options: [{ id: "o5", text: "Rent" }, { id: "o6", text: "Stock" }, { id: "o7", text: "Sales" }], chosen: [] },
  ],
  ...over,
});

beforeEach(() => {
  put.mockReset();
  post.mockReset();
  del.mockReset();
  goTo.mockReset();
});

describe("quiz authoring (M8.7 K1, K2, K4, K5, K11)", () => {
  it("shows the questions with the right answers and adds a several-answers question with its options", async () => {
    post.mockResolvedValue({ data: course() });
    render(<CourseEditor initial={course()} options={options} tab="structure" base="/x" />);
    const questions = screen.getByRole("region", { name: "Questions of Check your understanding" });
    expect(within(questions).getByText("Questions (2)")).toBeInTheDocument();
    expect(within(questions).getAllByText("(right answer)")).toHaveLength(2);
    expect(screen.getByText("Pass mark 70% · 2 attempts · Final quiz")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Add a question to Check your understanding" }));
    const form = screen.getByRole("form", { name: "New question in Check your understanding" });
    fireEvent.change(within(form).getByLabelText("Type of question"), { target: { value: "several" } });
    fireEvent.change(within(form).getByLabelText("Question"), { target: { value: "Which are costs?" } });
    fireEvent.change(within(form).getByLabelText("Option 1"), { target: { value: "Rent" } });
    fireEvent.change(within(form).getByLabelText("Option 2"), { target: { value: "Sales" } });
    fireEvent.click(within(form).getByRole("button", { name: "Add an option" }));
    fireEvent.change(within(form).getByLabelText("Option 3"), { target: { value: "Stock" } });
    fireEvent.click(within(form).getByRole("checkbox", { name: "Right answer: option 3" }));
    fireEvent.click(within(form).getByRole("button", { name: "Add question" }));
    await waitFor(() =>
      expect(post).toHaveBeenCalledWith("/learning/authoring/courses/k1/items/q1/questions", {
        kind: "several",
        text: "Which are costs?",
        explanation: null,
        options: [
          { text: "Rent", is_correct: true },
          { text: "Sales", is_correct: false },
          { text: "Stock", is_correct: true },
        ],
      }),
    );
  });

  it("moves a question by sending the quiz's new order, and sends the settings with an item", async () => {
    put.mockResolvedValue({ data: course() });
    render(<CourseEditor initial={course()} options={options} tab="structure" base="/x" />);
    expect(screen.getByRole("button", { name: "Move question 1 up" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Move question 1 down" }));
    await waitFor(() => expect(put).toHaveBeenCalledWith("/learning/authoring/courses/k1/items/q1/questions/order", { question_ids: ["qq2", "qq1"] }));

    fireEvent.click(screen.getByRole("button", { name: "Edit item Check your understanding" }));
    const form = screen.getByRole("form", { name: "Change item Check your understanding" });
    fireEvent.change(within(form).getByLabelText("Pass mark (%)"), { target: { value: "80" } });
    fireEvent.change(within(form).getByLabelText("Attempts allowed"), { target: { value: "" } });
    fireEvent.click(within(form).getByRole("button", { name: "Save item" }));
    await waitFor(() =>
      expect(put).toHaveBeenCalledWith("/learning/authoring/courses/k1/items/q1", { title: "Check your understanding", required: true, pass_mark: 80, max_attempts: null, is_final: true }),
    );
  });

  it("shows instructors the questions without answers (§5)", () => {
    render(<ItemView item={quizItem(false)} />);
    expect(screen.getByText("Which book records cash?", { exact: false })).toBeInTheDocument();
    expect(screen.queryByText("(right answer)")).not.toBeInTheDocument();
    expect(screen.queryByText(/Explanation/)).not.toBeInTheDocument();
  });
});

describe("a quiz in the learning view (M8.7 K5 to K7)", () => {
  it("starts the quiz and opens its page; there is no Mark as done", async () => {
    post.mockResolvedValue({ data: attempt() });
    render(<LearningView initial={enrolment(state())} />);
    expect(screen.getByText("Not started yet.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Mark as done/ })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Start the quiz: Check your understanding" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/items/q1/attempts");
    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/app/learning/my/e1/quiz/a1"));
  });

  it("says when the quiz is passed or out of attempts, with no way to start again", () => {
    const { unmount } = render(<LearningView initial={enrolment(state({ passed: true, best_score: 100, attempts_used: 1, last_attempt_id: "a1" }))} />);
    expect(screen.getByText("Passed. Best score 100%.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "See your last result: Check your understanding" })).toHaveAttribute("href", "/app/learning/my/e1/quiz/a1");
    expect(screen.queryByRole("button", { name: /quiz|Try again/ })).not.toBeInTheDocument();
    unmount();
    render(<LearningView initial={enrolment(state({ out_of_attempts: true, best_score: 50, attempts_used: 2, last_attempt_id: "a2" }))} />);
    expect(screen.getByText("You've used all your attempts at this quiz. Best score 50%.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /quiz|Try again/ })).not.toBeInTheDocument();
  });

  it("offers Try again after a failed attempt", () => {
    render(<LearningView initial={enrolment(state({ attempts_used: 1, best_score: 50, last_attempt_id: "a1" }))} />);
    expect(screen.getByText("Not passed yet. Best score 50%. 1 of 2 attempts left.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Try again: Check your understanding" })).toBeInTheDocument();
  });
});

describe("taking a quiz (M8.7 K9, K10)", () => {
  it("saves each choice, confirms before submitting and names the unanswered questions", async () => {
    put.mockImplementation((_url: string, body: { option_ids: string[] }) =>
      Promise.resolve({ data: attempt({ questions: attempt().questions.map((q) => (q.id === "qq1" ? { ...q, chosen: body.option_ids } : q)) }) }),
    );
    post.mockResolvedValue({ data: attempt({ status: "submitted", score: 50, passed: false, submitted_at: "2026-12-17T10:05:00Z", quiz: { ...state({ attempts_used: 1, best_score: 50 }), item_id: "q1", title: "Check your understanding" } }) });
    render(<QuizTaking enrolment="e1" initial={attempt()} />);
    const quiz = screen.getByRole("form", { name: "Quiz: Check your understanding" });
    const first = within(quiz).getByRole("group", { name: "Question 1 of 2: Which book records cash?" });
    fireEvent.click(within(first).getByRole("radio", { name: "Cash book" }));
    expect(put).toHaveBeenCalledWith("/learning/enrolments/e1/attempts/a1/answers/qq1", { option_ids: ["o1"] });
    await screen.findByText("Answer to question 1 saved.");

    fireEvent.click(screen.getByRole("button", { name: "Submit answers" }));
    expect(screen.getByText("Question 2 is not answered. Unanswered questions count as wrong.")).toBeInTheDocument();
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: "Yes, submit" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/attempts/a1/submit");
    await screen.findByRole("heading", { name: "Not passed this time" });
    expect(screen.getByText("Your score: 50%. The pass mark is 70%.")).toBeInTheDocument();
    expect(screen.getByText("You have 1 of 2 attempts left.")).toBeInTheDocument();
    expect(screen.getByText("You'll see which questions you got right once you pass the quiz or use every attempt.")).toBeInTheDocument();
    expect(screen.queryByText("You got this wrong.")).not.toBeInTheDocument();
    expect(within(first).getByRole("radio", { name: "Cash book" })).toBeDisabled();
    expect(screen.getByRole("link", { name: "Back to the course" })).toHaveAttribute("href", "/app/learning/my/e1#item-q1");
  });

  it("shows right and wrong with explanations once revealed, and starts another attempt", async () => {
    const done = attempt({
      status: "submitted",
      score: 50,
      passed: false,
      reveal: true,
      quiz: { ...state({ attempts_used: 1, best_score: 50, max_attempts: null }), item_id: "q1", title: "Check your understanding" },
      questions: [
        { ...attempt().questions[0], chosen: ["o1"], right: true, explanation: "The cash book." },
        { ...attempt().questions[1], chosen: [], right: false, explanation: null },
      ],
    });
    post.mockResolvedValue({ data: attempt({ id: "a2", attempt_no: 2 }) });
    render(<QuizTaking enrolment="e1" initial={done} />);
    expect(screen.getByText("You got this right.")).toBeInTheDocument();
    expect(screen.getByText("Not answered.")).toBeInTheDocument();
    expect(screen.getByText("The cash book.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Try again" }));
    expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/items/q1/attempts");
    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/app/learning/my/e1/quiz/a2"));
  });
});

describe("quiz results for providers (M8.7 K13)", () => {
  it("shows each learner's result, not their answers", () => {
    render(
      <CourseLearners
        learners={[
          { id: "e1", first_name: "Chanda", version_no: 1, status: "completed", percent: 100, last_activity_at: null, completed_at: null, quizzes: [{ item_id: "q1", title: "Final check", passed: true, best_score: 100, attempts_used: 2 }] },
          { id: "e2", first_name: "Mulenga", version_no: 1, status: "active", percent: 0, last_activity_at: null, completed_at: null, quizzes: [{ item_id: "q1", title: "Final check", passed: false, best_score: null, attempts_used: 0 }] },
        ]}
      />,
    );
    expect(screen.getByRole("columnheader", { name: "Quizzes" })).toBeInTheDocument();
    expect(screen.getByText("Final check: Passed, 100% (2 attempts)")).toBeInTheDocument();
    expect(screen.getByText("Final check: Not taken")).toBeInTheDocument();
  });

  it("words the rules and standing", () => {
    expect(quizRules({ pass_mark: 60, max_attempts: null })).toBe("Pass mark 60% · any number of attempts");
    expect(quizRules({ pass_mark: 70, max_attempts: 1, is_final: false })).toBe("Pass mark 70% · 1 attempt");
    expect(quizStanding(state({ open_attempt_id: "a1" }))).toBe("You have an attempt in progress.");
  });
});
