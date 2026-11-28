import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

import type { CertificationRecord, CountryOption, EducationRecord } from "@/lib/auth/types";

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
const { EducationManager } = await import("./education-manager");
const { CertificationManager } = await import("./certification-manager");
const { formatMonth, moved } = await import("./record-parts");

const countries: CountryOption[] = [
  { id: "c-ke", slug: "ke", iso_alpha2: "KE", name: "Kenya" },
  { id: "c-zm", slug: "zm", iso_alpha2: "ZM", name: "Zambia" },
];
const selfDeclared = { status: "self_declared", label: "Self-declared" };

const edu = (id: string, qualification: string, overrides: Partial<EducationRecord> = {}): EducationRecord => ({
  id,
  level: "bachelors",
  institution_name: "University of Zambia",
  qualification,
  field_of_study: null,
  country: null,
  location: null,
  start_date: "2019-01",
  end_date: "2023-01",
  status: "completed",
  grade: null,
  description: null,
  position: 0,
  verification: selfDeclared,
  ...overrides,
});

const cert = (overrides: Partial<CertificationRecord> = {}): CertificationRecord => ({
  id: "cert-1",
  name: "First Aid",
  issuer: "Red Cross",
  issued_on: "2020-01",
  expires_on: "2022-01",
  is_expired: true,
  credential_id: null,
  credential_url: "https://example.org/verify",
  position: 0,
  verification: selfDeclared,
  ...overrides,
});

describe("record helpers", () => {
  it("formats months and computes moves", () => {
    expect(formatMonth("2023-01")).toBe("Jan 2023");
    expect(moved([{ id: "a" }, { id: "b" }, { id: "c" }], 2, -1)).toEqual(["a", "c", "b"]);
    expect(moved([{ id: "a" }, { id: "b" }], 0, -1)).toEqual(["a", "b"]);
  });
});

describe("EducationManager", () => {
  beforeEach(() => {
    Object.values(api).forEach((fn) => fn.mockReset());
  });

  it("shows an empty state and the self-declared note", () => {
    render(<EducationManager initial={[]} countries={countries} limit={20} />);
    expect(screen.getByText("No education added yet")).toBeInTheDocument();
    expect(screen.getByText(/shown as self-declared/)).toBeInTheDocument();
  });

  it("marks every record self-declared and never verified", () => {
    render(<EducationManager initial={[edu("a", "BSc Statistics"), edu("b", "Diploma")]} countries={countries} limit={20} />);
    expect(screen.getAllByText("Self-declared")).toHaveLength(2);
    expect(screen.queryByText(/verified/i)).toBeNull();
  });

  it("defaults the country to Zambia and relabels the end date while studying", () => {
    render(<EducationManager initial={[]} countries={countries} limit={20} />);
    fireEvent.click(screen.getByRole("button", { name: "Add education" }));
    expect((screen.getByLabelText("Country (optional)") as HTMLSelectElement).value).toBe("c-zm");
    expect(screen.getByLabelText("End month")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("radio", { name: "Currently studying" }));
    expect(screen.getByLabelText("Expected completion (optional)")).toBeInTheDocument();
  });

  it("allows saving without a country and shows field errors from the API", async () => {
    api.post.mockImplementation(() => Promise.reject(new ApiError(422, "Invalid", { end_date: ["The end date cannot be before the start date."] })));
    render(<EducationManager initial={[]} countries={countries} limit={20} />);
    fireEvent.click(screen.getByRole("button", { name: "Add education" }));
    fireEvent.change(screen.getByLabelText("Country (optional)"), { target: { value: "" } });
    fireEvent.click(screen.getByRole("button", { name: "Save education" }));

    await waitFor(() => expect(api.post).toHaveBeenCalled());
    expect((api.post.mock.calls[0] as [string, Record<string, unknown>])[1]).toMatchObject({ country_id: null });
    expect(await screen.findByText("The end date cannot be before the start date.")).toBeInTheDocument();
  });

  it("reorders with move buttons and sends the exact set of ids", async () => {
    api.put.mockResolvedValue({ data: [edu("b", "Diploma"), edu("a", "BSc Statistics")] });
    render(<EducationManager initial={[edu("a", "BSc Statistics"), edu("b", "Diploma")]} countries={countries} limit={20} />);
    expect(screen.getByRole("button", { name: "Move up: BSc Statistics, University of Zambia" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Move down: BSc Statistics, University of Zambia" }));

    await waitFor(() => expect(api.put).toHaveBeenCalledWith("/me/talent/education/order", { ids: ["b", "a"] }));
    const items = within(screen.getByRole("list", { name: "Your education" })).getAllByRole("listitem");
    expect(items[0]).toHaveTextContent("Diploma");
  });

  it("asks for confirmation before deleting", async () => {
    api.delete.mockResolvedValue(undefined);
    api.get.mockResolvedValue({ data: [] });
    render(<EducationManager initial={[edu("a", "BSc Statistics")]} countries={countries} limit={20} />);
    fireEvent.click(screen.getByRole("button", { name: /Delete BSc Statistics/ }));
    expect(screen.getByText("Delete this record? This cannot be undone.")).toBeInTheDocument();
    expect(api.delete).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: "Delete" }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith("/me/talent/education/a"));
  });

  it("disables adding at the limit", () => {
    render(<EducationManager initial={[edu("a", "BSc")]} countries={countries} limit={1} />);
    expect(screen.getByRole("button", { name: "Add education" })).toBeDisabled();
  });
});

describe("CertificationManager", () => {
  it("says certifications are optional and do not affect completion", () => {
    render(<CertificationManager initial={[]} limit={50} />);
    expect(screen.getByText(/optional and do not affect your profile completion/)).toBeInTheDocument();
    expect(screen.getByText("No certifications added yet")).toBeInTheDocument();
  });

  it("labels expired certifications by date only, with a safe credential link", () => {
    render(<CertificationManager initial={[cert()]} limit={50} />);
    expect(screen.getByText("Expired")).toBeInTheDocument();
    expect(screen.queryByText(/fraud|fake|invalid|not genuine/i)).toBeNull();
    expect(screen.getByText("Self-declared")).toBeInTheDocument();
    const link = screen.getByRole("link", { name: /Credential link/ });
    expect(link).toHaveAttribute("rel", "noopener noreferrer nofollow");
    expect(link).toHaveAttribute("target", "_blank");
  });

  it("shows no Expired label for current or non-expiring certifications", () => {
    render(<CertificationManager initial={[cert({ is_expired: false, expires_on: null })]} limit={50} />);
    expect(screen.queryByText("Expired")).toBeNull();
    expect(screen.getByText(/Does not expire/)).toBeInTheDocument();
  });
});
