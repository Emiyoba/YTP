import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { nameProblem, NOT_ACCREDITATION, type AdminCertificate, type Certificate } from "@/lib/certificates";
import type { CourseLearner } from "@/lib/enrolments";

const post = vi.fn();
vi.mock("@/lib/api-client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api-client")>()),
  api: { post: (...a: unknown[]) => post(...a), put: vi.fn(), delete: vi.fn(), get: vi.fn() },
  describeError: (e: unknown) => (e instanceof Error ? e.message : "Something went wrong."),
}));
vi.mock("next/navigation", () => ({ usePathname: () => "/app/learning/my", useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));
const goTo = vi.fn();
vi.mock("@/lib/navigation", () => ({ goTo: (u: string) => goTo(u) }));

const { CertificatePanel, CertificateCard } = await import("./certificate-panel");
const { AdminCertificateView } = await import("./admin-certificates");
const { CourseLearners } = await import("./course-learners");

const certificate = (over: Partial<Certificate> = {}): Certificate => ({
  id: "c1",
  kind: "certificate",
  reference: "YTP-ABCD-EFGH-JKLM-NPQR",
  status: "valid",
  holder_name: "Chanda Mwale",
  course_title: "Bookkeeping basics",
  version_no: 1,
  provider_name: "Mwila Phiri Training",
  issued_at: "2026-12-17T10:00:00Z",
  verify_url: "http://localhost:3000/certificates/verify/YTP-ABCD-EFGH-JKLM-NPQR",
  revoked_at: null,
  revocation_reason: null,
  appeal: null,
  can_appeal: false,
  on_profile: false,
  enrolment_id: "e1",
  ...over,
});

beforeEach(() => {
  post.mockReset();
  goTo.mockReset();
});

describe("getting a certificate (M8.8 L1, L3)", () => {
  it("checks the name, asks to confirm it and issues it", async () => {
    post.mockResolvedValue({ data: certificate() });
    render(<CertificatePanel enrolmentId="e1" certificate={null} canGet="certificate" defaultName="Chanda Mwale" reload="/app/learning/my/e1" />);
    const form = screen.getByRole("form", { name: "Get your certificate" });
    const field = within(form).getByLabelText("Name to print");
    expect(field).toHaveValue("Chanda Mwale");
    fireEvent.change(field, { target: { value: "Chanda 2" } });
    fireEvent.click(within(form).getByRole("button", { name: "Get your certificate" }));
    expect(screen.getByText("Use 2 to 120 letters, spaces, hyphens, apostrophes or full stops.")).toBeInTheDocument();
    expect(post).not.toHaveBeenCalled();

    fireEvent.change(field, { target: { value: "  Chanda   Mwale-Banda " } });
    fireEvent.click(within(form).getByRole("button", { name: "Get your certificate" }));
    expect(screen.getByRole("alertdialog")).toHaveTextContent("Print “Chanda Mwale-Banda” on your certificate? You can't change it afterwards.");
    fireEvent.click(screen.getByRole("button", { name: "Yes, issue it" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith("/learning/enrolments/e1/certificate", { name: "Chanda Mwale-Banda" }));
    expect(goTo).toHaveBeenCalledWith("/app/learning/my/e1");
    expect(screen.getByText(NOT_ACCREDITATION)).toBeInTheDocument();
  });

  it("offers a record of completion in its own words, and nothing when the course issues nothing", () => {
    const { rerender } = render(<CertificatePanel enrolmentId="e1" certificate={null} canGet="record" defaultName="Chanda Mwale" reload="/x" />);
    expect(screen.getByRole("heading", { name: "Your record of completion" })).toBeInTheDocument();
    expect(screen.getByRole("form", { name: "Get your record of completion" })).toBeInTheDocument();
    rerender(<CertificatePanel enrolmentId="e1" certificate={null} canGet={null} defaultName="Chanda Mwale" reload="/x" />);
    expect(screen.queryByRole("form")).not.toBeInTheDocument();
  });

  it("checks names like the server", () => {
    expect(nameProblem("Chanda N'gandu-Mwale")).toBeNull();
    expect(nameProblem("Zoë Mwale Jr.")).toBeNull();
    expect(nameProblem("C")).not.toBeNull();
    expect(nameProblem("<b>Chanda</b>")).not.toBeNull();
  });
});

describe("the holder's certificate (M8.8 L7, L8, L11, L12)", () => {
  it("offers the PDF, the profile and the verification page while valid", async () => {
    post.mockResolvedValue({ data: certificate({ on_profile: true }) });
    render(<CertificateCard certificate={certificate()} reload="/app/learning/my" />);
    expect(screen.getByText("YTP-ABCD-EFGH-JKLM-NPQR")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Download the PDF: Bookkeeping basics" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Check it on the verification page/ })).toHaveAttribute("href", "/certificates/verify/YTP-ABCD-EFGH-JKLM-NPQR");
    fireEvent.click(screen.getByRole("button", { name: "Add to my profile: Bookkeeping basics" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith("/learning/certificates/c1/profile"));
    expect(goTo).toHaveBeenCalledWith("/app/learning/my");
  });

  it("shows a revocation with its reason and sends one appeal", async () => {
    post.mockResolvedValue({ data: certificate() });
    render(<CertificateCard certificate={certificate({ status: "revoked", revoked_at: "2026-12-18T10:00:00Z", revocation_reason: "The quiz answers were shared.", can_appeal: true })} reload="/x" />);
    expect(screen.getByText("Reason: The quiz answers were shared.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Download the PDF/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Add to my profile/ })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Appeal this decision" }));
    const form = screen.getByRole("form", { name: "Appeal against the revocation of Bookkeeping basics" });
    fireEvent.change(within(form).getByLabelText("Why the decision should change"), { target: { value: "I worked alone on every question." } });
    fireEvent.click(within(form).getByRole("button", { name: "Send the appeal" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith("/learning/certificates/c1/appeal", { text: "I worked alone on every question." }));
  });

  it("says what happened to an appeal", () => {
    render(
      <CertificateCard
        certificate={certificate({ appeal: { text: "I worked alone.", appealed_at: "2026-12-18T10:00:00Z", outcome: "restored", reason: "The answers were the learner's own.", decided_at: "2026-12-19T10:00:00Z" } })}
        reload="/x"
      />,
    );
    expect(screen.getByText("Your appeal was upheld: the certificate is valid again.")).toBeInTheDocument();
    expect(screen.getByText("Decision: The answers were the learner's own.")).toBeInTheDocument();
  });
});

describe("staff (M8.8 L10, L11)", () => {
  const admin = (over: Partial<AdminCertificate> = {}): AdminCertificate => ({
    id: "c1",
    kind: "certificate",
    reference: "YTP-ABCD-EFGH-JKLM-NPQR",
    status: "valid",
    holder_name: "Chanda Mwale",
    course_title: "Bookkeeping basics",
    version_no: 1,
    provider_name: "Mwila Phiri Training",
    issued_at: "2026-12-17T10:00:00Z",
    revoked_at: null,
    appealed_at: null,
    revocation_reason: null,
    revoked_by: null,
    appeal: null,
    replaces: null,
    replaced_by: null,
    events: [{ event: "issued", reason: null, at: "2026-12-17T10:00:00Z", by_me: false }],
    can_decide: false,
    ...over,
  });

  it("revokes with a reason the holder sees", async () => {
    post.mockResolvedValue({ data: admin({ id: "c2" }) });
    render(<AdminCertificateView certificate={admin()} />);
    fireEvent.click(screen.getByRole("button", { name: "Revoke" }));
    const revoke = screen.getByRole("form", { name: "Revoke this certificate" });
    fireEvent.click(within(revoke).getByRole("button", { name: "Revoke it" }));
    expect(screen.getByText("Give a reason of at least 10 characters.")).toBeInTheDocument();
    fireEvent.change(within(revoke).getByLabelText("Reason (the holder sees it)"), { target: { value: "The quiz answers were shared." } });
    fireEvent.click(within(revoke).getByRole("button", { name: "Revoke it" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith("/admin/learning/certificates/c1/revoke", { reason: "The quiz answers were shared." }));
  });

  it("reissues with a corrected name and opens the new one", async () => {
    post.mockResolvedValue({ data: admin({ id: "c2" }) });
    render(<AdminCertificateView certificate={admin()} />);
    fireEvent.click(screen.getByRole("button", { name: "Reissue with a correction" }));
    const reissue = screen.getByRole("form", { name: "Reissue this certificate" });
    fireEvent.change(within(reissue).getByLabelText("Corrected name to print"), { target: { value: "Chanda Mwale-Banda" } });
    fireEvent.change(within(reissue).getByLabelText("What was corrected"), { target: { value: "Spelling of the surname." } });
    fireEvent.click(within(reissue).getByRole("button", { name: "Reissue it" }));
    await waitFor(() => expect(post).toHaveBeenCalledWith("/admin/learning/certificates/c1/reissue", { name: "Chanda Mwale-Banda", reason: "Spelling of the surname." }));
    await waitFor(() => expect(goTo).toHaveBeenCalledWith("/app/admin/learning/certificates/c2"));
  });

  it("lets only a different administrator decide an appeal", () => {
    const revoked = { status: "revoked" as const, revocation_reason: "The quiz answers were shared.", revoked_at: "2026-12-18T10:00:00Z", appeal: { text: "I worked alone.", appealed_at: "2026-12-18T11:00:00Z", outcome: null, reason: null, decided_by: null, decided_at: null } };
    const { rerender } = render(<AdminCertificateView certificate={admin({ ...revoked, can_decide: false })} />);
    expect(screen.queryByRole("button", { name: "Decide the appeal" })).not.toBeInTheDocument();
    expect(screen.getByText("Waiting for a decision by a different administrator: you revoked this one.")).toBeInTheDocument();
    rerender(<AdminCertificateView certificate={admin({ ...revoked, can_decide: true })} />);
    fireEvent.click(screen.getByRole("button", { name: "Decide the appeal" }));
    expect(screen.getByRole("form", { name: "Decision on the appeal" })).toBeInTheDocument();
  });
});

describe("providers (M8.8 L13)", () => {
  it("show whether a certificate or record was issued, never its reference", () => {
    const learner = (over: Partial<CourseLearner>): CourseLearner => ({ id: "e1", first_name: "Chanda", version_no: 1, status: "completed", percent: 100, last_activity_at: null, completed_at: null, ...over });
    render(<CourseLearners learners={[learner({ certificate: "certificate" }), learner({ id: "e2", first_name: "Mutale", certificate: null, status: "active", percent: 50 })]} />);
    expect(screen.getByText("1 learner has received a certificate or record.")).toBeInTheDocument();
    expect(screen.getByRole("row", { name: /Chanda/ })).toHaveTextContent("Certificate issued");
    expect(screen.getByRole("row", { name: /Mutale/ })).toHaveTextContent("None");
  });
});
