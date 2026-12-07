import { describe, expect, it } from "vitest";

import type { Opportunity } from "@/lib/auth/types";
import { describeFilters, filtersFromValues, interviewTime, jobPostingJsonLd, jsonLdText, searchHref, suggestName } from "@/lib/job-alerts";

const opportunity = (over: Partial<Opportunity> = {}): Opportunity => ({
  id: "o1",
  type: "job",
  title: "Solar technician",
  status: "open",
  organisation: { id: "org1", name: "Copperbelt Solar Ltd", logo_url: "https://api.example/logo.png", verified_at: "2026-12-01T00:00:00Z", location: null },
  province: "Copperbelt",
  town: "Kitwe",
  work_arrangement: "on_site",
  employment_type: "full_time",
  experience_level: "entry",
  is_paid: null,
  pay: { min: 6000, max: 8000, period: "month" },
  duration_weeks: null,
  openings: 1,
  closes_at: "2027-01-15T21:59:59Z",
  closing_date: "2027-01-15",
  published_at: "2026-12-07T08:00:00Z",
  description: "Install systems.",
  responsibilities: "Install panels.",
  requirements: "A certificate.",
  education_level: null,
  opens_on: "2026-12-07",
  supervisor_role: null,
  learning_objectives: null,
  counts_as_attachment: null,
  questions: [],
  skills: [],
  terms_changed_at: [],
  ...over,
});

describe("saved searches (M3.9.1)", () => {
  it("keeps only the saved filters and turns the remote province choice into remote", () => {
    expect(filtersFromValues({ q: " solar ", province: "remote", sort: "newest", page: "2", closing_soon: "1", type: "job" })).toEqual({ q: "solar", type: "job", remote: true });
    expect(searchHref({ q: "solar", remote: true })).toBe("/opportunities?q=solar&province=remote");
    expect(searchHref({})).toBe("/opportunities");
  });

  it("describes a search in words, with names for provinces", () => {
    const names = { provinces: [{ id: "p1", name: "Copperbelt" }] };
    expect(describeFilters({ q: "solar", type: "internship", province: "p1", paid: "paid" }, names)).toBe("“solar” · Internships · Copperbelt · Paid");
    expect(describeFilters({})).toBe("All opportunities");
    expect(suggestName({ q: "solar" })).toBe("solar");
  });
});

describe("interviews (M3.9.3)", () => {
  it("shows the time and length in Lusaka time", () => {
    expect(interviewTime({ starts_at: "2026-12-15T08:30:00Z", duration_minutes: 45 })).toBe("Tuesday, 15 December 2026, 10:30 to 11:15 (Lusaka time)");
  });
});

describe("Google job-listing data (M3.9.4)", () => {
  it("describes an open opportunity with its place, pay and organisation", () => {
    const data = JSON.parse(JSON.stringify(jobPostingJsonLd(opportunity(), "https://ytp.example/")));
    expect(data["@type"]).toBe("JobPosting");
    expect(data.employmentType).toBe("FULL_TIME");
    expect(data.validThrough).toBe("2027-01-15T21:59:59Z");
    expect(data.url).toBe("https://ytp.example/opportunities/o1");
    expect(data.hiringOrganization).toMatchObject({ name: "Copperbelt Solar Ltd", logo: "https://api.example/logo.png" });
    expect(data.jobLocation.address).toEqual({ "@type": "PostalAddress", addressLocality: "Kitwe", addressRegion: "Copperbelt", addressCountry: "ZM" });
    expect(data.baseSalary).toEqual({ "@type": "MonetaryAmount", currency: "ZMW", value: { "@type": "QuantitativeValue", minValue: 6000, maxValue: 8000, unitText: "MONTH" } });
    expect(data.description).toContain("Responsibilities:\nInstall panels.");
  });

  it("marks remote work and internships, and gives nothing for a closed opportunity", () => {
    const remote = JSON.parse(JSON.stringify(jobPostingJsonLd(opportunity({ type: "internship", work_arrangement: "remote", pay: null }), "https://ytp.example")));
    expect(remote.jobLocationType).toBe("TELECOMMUTE");
    expect(remote.applicantLocationRequirements).toEqual({ "@type": "Country", name: "Zambia" });
    expect(remote.employmentType).toEqual(["INTERN", "FULL_TIME"]);
    expect(remote.baseSalary).toBeUndefined();
    expect(jobPostingJsonLd(opportunity({ status: "closed" }), "https://ytp.example")).toBeNull();
  });

  it("never lets the data close the script element early", () => {
    expect(jsonLdText({ title: "</script><script>alert(1)</script>" })).not.toContain("</script>");
  });
});
