import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { cohortDates, showCount, splitEmails, type CohortDetail, type CohortReport, type LearnerCohort } from "@/lib/cohorts";
import type { CourseLearner } from "@/lib/enrolments";

const post = vi.fn();
const patch = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), patch: (...a: unknown[]) => patch(...a), put: vi.fn(), delete: vi.fn(), get: vi.fn() },
  describeError: (e: unknown) => (e instanceof Error ? e.message : "Something went wrong."),
}));
const push = vi.fn();
vi.mock("next/navigation", () => ({ usePathname: () => "/app/learning/my", useRouter: () => ({ push, refresh: vi.fn() }) }));

const { CohortsManager, CohortManager } = await import("./cohorts");
const { LearnerCohorts, JoinCohort } = await import("./learner-cohorts");
const { CohortReportTables } = await import("./cohort-reports");
const { CourseLearners } = await import("./course-learners");
const { EnrolPanel } = await import("./enrol-panel");

const ORG = "0198f000-0000-7000-8000-000000000001";
const courses = [
  { id: "c1", title: "Bookkeeping basics", access: "open" },
  { id: "c2", title: "Pricing for traders", access: "cohort" },
];

const detail = (over: Partial<CohortDetail> = {}): CohortDetail => ({
  id: "k1",
  name: "Ndola market traders 2027",
  status: "open",
  places: 20,
  starts_on: "2027-01-10",
  ends_on: "2027-03-31",
  sponsor: null,
  joined: 1,
  note: null,
  agreement_id: null,
  agreement_cancelled: false,
  courses: [{ id: "c1" }],
  link: { enabled: false, code: null },
  members: [{ first_name: "Chanda", joined_on: "2027-01-11", left: false, courses: [{ course_id: "c1", title: "Bookkeeping basics", status: "active", percent: 40 }] }],
  invitations: [{ id: "i1", email: "chanda@example.org", status: "joined", sent_at: "2027-01-10T08:00:00Z", expires_at: null }],
  ...over,
});

const learnerCohort = (over: Partial<LearnerCohort> = {}): LearnerCohort => ({
  id: "k1",
  name: "Ndola market traders 2027",
  note: "We meet on Saturdays.",
  organisation: "Kitwe Skills Trust",
  status: "open",
  starts_on: "2027-01-10",
  ends_on: null,
  sponsor: "Copperbelt Youth Fund",
  courses: [{ slug: "bookkeeping-basics", title: "Bookkeeping basics" }],
  shared: ["Kitwe Skills Trust will see your first name and your progress in these courses.", "This cohort is supported by Copperbelt Youth Fund. They see only totals, never your name."],
  ...over,
});

beforeEach(() => {
  post.mockReset();
  patch.mockReset();
  push.mockReset();
});

describe("helpers", () => {
  it("splits pasted addresses and shows small counts safely (S4, S12)", () => {
    expect(splitEmails(" A@Example.org, b@example.org;\nA@example.org  c@example.org ")).toEqual(["a@example.org", "b@example.org", "c@example.org"]);
    expect([0, 7, "fewer than 5", "hidden", undefined].map((c) => showCount(c as never))).toEqual(["0", "7", "Fewer than 5", "Not shown", "—"]);
    expect(cohortDates({ starts_on: "2027-01-10", ends_on: null })).toBe("From 10 January 2027");
    expect(cohortDates({ starts_on: "2027-01-10", ends_on: "2027-03-31" })).toBe("10 January 2027 to 31 March 2027");
  });
});

describe("running cohorts (S1, S2)", () => {
  it("creates a draft with its courses and opens its page", async () => {
    post.mockResolvedValue({ data: detail({ id: "k9", status: "draft" }) });
    render(<CohortsManager organisationId={ORG} cohorts={[]} courses={courses} agreements={[{ id: "a1", partner_name: "Copperbelt Youth Fund", ends_at: "2027-06-30T21:59:59Z" }]} />);
    const form = screen.getByRole("form", { name: "Create a cohort" });
    fireEvent.change(within(form).getByLabelText("Cohort name"), { target: { value: "Ndola traders" } });
    fireEvent.click(within(form).getByRole("checkbox", { name: /Pricing for traders/ }));
    fireEvent.change(within(form).getByLabelText("Sponsor (optional)"), { target: { value: "a1" } });
    fireEvent.click(within(form).getByRole("button", { name: "Create the cohort" }));
    await waitFor(() => expect(push).toHaveBeenCalledWith(`/app/employer/organisations/${ORG}/learning/cohorts/k9`));
    expect(post).toHaveBeenCalledWith(`/employer/organisations/${ORG}/learning/cohorts`, expect.objectContaining({ name: "Ndola traders", course_ids: ["c2"], agreement_id: "a1", places: "20" }));
  });

  it("shows validation messages from the server", async () => {
    const { ApiError } = await import("@/lib/api-client");
    post.mockRejectedValue(new ApiError(422, "Choose at least one course.", { course_ids: ["Choose at least one course."] }));
    render(<CohortsManager organisationId={ORG} cohorts={[]} courses={courses} agreements={[]} />);
    const form = screen.getByRole("form", { name: "Create a cohort" });
    expect(within(form).queryByLabelText("Sponsor (optional)")).not.toBeInTheDocument();
    fireEvent.change(within(form).getByLabelText("Cohort name"), { target: { value: "Ndola traders" } });
    fireEvent.click(within(form).getByRole("button", { name: "Create the cohort" }));
    expect(await within(form).findAllByText("Choose at least one course.")).toHaveLength(2);
  });

  it("an open cohort keeps its dates and courses fixed and shows first names only", () => {
    render(<CohortManager organisationId={ORG} initial={detail()} courses={courses} agreements={[]} />);
    const form = screen.getByRole("form", { name: "Change the cohort" });
    expect(within(form).queryByLabelText("Starts on")).not.toBeInTheDocument();
    expect(within(form).getByText("The dates, courses and sponsor are fixed once a cohort opens.")).toBeInTheDocument();
    const table = screen.getByRole("table", { name: "Learners in Ndola market traders 2027" });
    expect(table).toHaveTextContent("Chanda");
    expect(table).toHaveTextContent("Bookkeeping basics: 40%");
    expect(table).not.toHaveTextContent("chanda@example.org");
  });

  it("turns the link on and sends invitations without saying who has an account (S4, S5)", async () => {
    post.mockResolvedValueOnce({ data: detail({ link: { enabled: true, code: "ABCDEFGHJKLMNPQRSTUVWXYZ" } }) });
    render(<CohortManager organisationId={ORG} initial={detail()} courses={courses} agreements={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "Turn the link on" }));
    expect(await screen.findByText(/\/app\/learning\/join\/ABCDEFGHJKLMNPQRSTUVWXYZ$/)).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith(`/employer/organisations/${ORG}/learning/cohorts/k1/link`, { action: "on" });

    const form = screen.getByRole("form", { name: "Send cohort invitations" });
    fireEvent.change(within(form).getByLabelText("Email addresses"), { target: { value: "x@example.org, not-an-email" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the invitations" }));
    expect(await within(form).findByText("Check these addresses: not-an-email")).toBeInTheDocument();
    expect(post).toHaveBeenCalledTimes(1);

    post.mockResolvedValueOnce({ data: { sent: 1 }, invitations: [{ id: "i2", email: "x@example.org", status: "sent", sent_at: "2027-01-12T08:00:00Z", expires_at: "2027-02-11T08:00:00Z" }] });
    fireEvent.change(within(form).getByLabelText("Email addresses"), { target: { value: "x@example.org\ny@example.org" } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the invitations" }));
    expect(await within(form).findByText("1 invitation sent. 1 already had an open invitation or had joined.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Cancel: invitation to x@example.org" })).toBeInTheDocument();
  });
});

describe("the learner's side (S4 to S9)", () => {
  it("shows what is shared and joins", async () => {
    post.mockResolvedValue({ data: { joined_at: "2027-01-12T08:00:00Z", cohort: learnerCohort() } });
    render(<LearnerCohorts invitations={[{ id: "i1", expires_at: "2027-02-11T08:00:00Z", cohort: learnerCohort() }]} cohorts={[]} />);
    expect(screen.getByText("Kitwe Skills Trust will see your first name and your progress in these courses.")).toBeInTheDocument();
    expect(screen.getByText("This cohort is supported by Copperbelt Youth Fund. They see only totals, never your name.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Join the cohort: Ndola market traders 2027" }));
    expect(await screen.findByText("You joined Ndola market traders 2027. Its courses are in your list below.")).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith("/learning/invitations/i1/accept");
    expect(screen.getByRole("heading", { name: "My cohorts" })).toBeInTheDocument();
    expect(screen.queryByRole("heading", { name: "Cohort invitations" })).not.toBeInTheDocument();
  });

  it("declines without a reason, and shows nothing when there is nothing", async () => {
    post.mockResolvedValue({ data: { declined: true } });
    const { container, unmount } = render(<LearnerCohorts invitations={[]} cohorts={[]} />);
    expect(container).toBeEmptyDOMElement();
    unmount();
    render(<LearnerCohorts invitations={[{ id: "i1", expires_at: "2027-02-11T08:00:00Z", cohort: learnerCohort() }]} cohorts={[]} />);
    fireEvent.click(screen.getByRole("button", { name: "No thanks: Ndola market traders 2027" }));
    expect(await screen.findByText("Invitation declined.")).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith("/learning/invitations/i1/decline");
  });

  it("joins by link and reports a full cohort", async () => {
    const { ApiError } = await import("@/lib/api-client");
    post.mockRejectedValueOnce(new ApiError(409, "This cohort is full."));
    render(<JoinCohort code="ABCDEFGHJKLMNPQRSTUVWXYZ" cohort={learnerCohort()} joined={false} />);
    expect(screen.getByRole("heading", { level: 2, name: "Ndola market traders 2027" })).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Join the cohort" }));
    expect(await screen.findByText("This cohort is full.")).toBeInTheDocument();
    post.mockResolvedValueOnce({ data: {} });
    fireEvent.click(screen.getByRole("button", { name: "Join the cohort" }));
    expect(await screen.findByRole("link", { name: "Go to My learning" })).toBeInTheDocument();
  });

  it("a cohort-only course offers no open enrolment, but an enrolled learner carries on (S3)", () => {
    const { unmount } = render(<EnrolPanel slug="pricing" access="cohort" where="app" enrolment={null} />);
    expect(screen.getByText(/only through an organisation's cohort/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Enrol for free" })).not.toBeInTheDocument();
    unmount();
    render(
      <EnrolPanel
        slug="pricing"
        access="cohort"
        where="app"
        enrolment={{ id: "e1", status: "active", continue_item_id: null, progress: { percent: 25 } } as never}
      />,
    );
    expect(screen.getByRole("link", { name: "Continue" })).toBeInTheDocument();
  });
});

describe("counts only (S12, S13)", () => {
  it("reports suppressed numbers in words", () => {
    const report: CohortReport = {
      cohorts: [{ id: "k1", name: "Ndola traders", status: "open", sponsored: true, counts: { invited: 7, joined: 6, started: "fewer than 5", completed: "fewer than 5", certificates: 0 } }],
      courses: [{ cohort: "Ndola traders", cohort_id: "k1", course_id: "c1", title: "Bookkeeping basics", counts: { joined: 6, started: "fewer than 5", completed: "fewer than 5", certificates: 0 } }],
      totals: { invited: 7, joined: 6, started: "fewer than 5", completed: "hidden", certificates: 0 },
    };
    render(<CohortReportTables report={report} />);
    const byCohort = screen.getByRole("table", { name: "By cohort" });
    expect(within(byCohort).getAllByText("Fewer than 5")).toHaveLength(3);
    expect(within(byCohort).getByText("Not shown")).toBeInTheDocument();
    expect(within(byCohort).getByText("Sponsored")).toBeInTheDocument();
    expect(within(screen.getByRole("table", { name: "By course" })).queryByText("Invited")).not.toBeInTheDocument();
  });

  it("shows and filters the Learners tab by cohort", () => {
    const learner = (id: string, first_name: string, cohort: string | null): CourseLearner =>
      ({ id, first_name, version_no: 1, status: "active", percent: 10, last_activity_at: null, completed_at: null, certificate: null, cohort, quizzes: [] }) as CourseLearner;
    render(<CourseLearners learners={[learner("1", "Chanda", "Ndola traders"), learner("2", "Mutale", null)]} />);
    expect(screen.getByRole("columnheader", { name: "Cohort" })).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Show"), { target: { value: "Ndola traders" } });
    expect(screen.getByText("Chanda")).toBeInTheDocument();
    expect(screen.queryByText("Mutale")).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Show"), { target: { value: "-" } });
    expect(screen.getByText("Mutale")).toBeInTheDocument();
  });
});
