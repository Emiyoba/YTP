import { render, screen, within } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("next/navigation", () => ({ usePathname: () => "/learning", useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

import { CatalogueView } from "@/components/learning/catalogue";
import { CatalogueCoursePage, CourseUnavailable } from "@/components/learning/catalogue-course";
import { catalogueQuery, hoursText, itemsText, type CatalogueCourse, type CataloguePage, type CatalogueSearch } from "@/lib/catalogue";

const course = (over: Partial<CatalogueCourse> = {}): CatalogueCourse => ({
  slug: "bookkeeping-basics-ab12cd",
  title: "Bookkeeping basics",
  summary: "Keep simple books for a market stall.",
  category: { slug: "business", name: "Business and enterprise" },
  level: "beginner",
  language: "en",
  language_other: null,
  estimated_hours: 2,
  has_image: false,
  provider: { name: "Mwila Phiri Training", kind: "trainer" },
  published_at: "2026-12-16T10:00:00Z",
  ...over,
});

const search = (data: CatalogueCourse[], over: Partial<CatalogueSearch> = {}): CatalogueSearch => ({
  data,
  meta: { current_page: 1, last_page: 1, total: data.length },
  categories: [
    { slug: "business", name: "Business and enterprise", courses: data.length },
    { slug: "digital", name: "Digital skills", courses: 0 },
  ],
  ...over,
});

const page = (over: Partial<CataloguePage> = {}): CataloguePage => ({
  ...course(),
  objectives: ["Record sales", "See your profit"],
  access: "open",
  prerequisites: "Basic reading and arithmetic.",
  provider: { name: "Mwila Phiri Training", kind: "trainer", about: "Bookkeeping for traders since 2015.", organisation_id: null },
  outline: [{ title: "Getting started", summary: null, lessons: [{ title: "Why keep books", items: { text: 2, video: 1 }, required: 3 }] }],
  ...over,
});

describe("the Learning Centre catalogue (M8.5)", () => {
  it("says honestly that the first courses are on their way when there are none (B12)", () => {
    render(<CatalogueView values={{}} result={{ status: "ok", data: search([]) }} base="/learning" />);
    expect(screen.getByText("The first courses are on their way.")).toBeInTheDocument();
    expect(screen.getByText(/Training Partner role/)).toBeInTheDocument();
    expect(screen.getByRole("search", { name: "Find a course" })).toBeInTheDocument();
  });

  it("shows categories with courses and every course, newest first, when nothing is chosen", () => {
    render(<CatalogueView values={{}} result={{ status: "ok", data: search([course()]) }} base="/app/learning" />);
    const categories = screen.getByRole("list", { name: "Categories" });
    expect(within(categories).getAllByRole("link")).toHaveLength(1); // empty categories are left out
    expect(within(categories).getByRole("link", { name: /Business and enterprise/ })).toHaveAttribute("href", "/app/learning?category=business");
    expect(screen.getByRole("heading", { name: "All courses, newest first" })).toBeInTheDocument();
    const card = within(screen.getByRole("list", { name: "Courses" })).getByRole("article");
    expect(within(card).getByRole("link", { name: "Bookkeeping basics" })).toHaveAttribute("href", "/app/learning/bookkeeping-basics-ab12cd");
    expect(card).toHaveTextContent("Mwila Phiri Training · individual trainer");
    expect(card).toHaveTextContent("Beginner · About 2 hours · English");
  });

  it("counts results when searching, keeps the choices in the form, and offers to clear them", () => {
    const { unmount } = render(<CatalogueView values={{ q: "books", level: "beginner" }} result={{ status: "ok", data: search([course()]) }} base="/learning" />);
    expect(screen.getByRole("heading", { name: "1 course" })).toBeInTheDocument();
    expect(screen.queryByRole("list", { name: "Categories" })).toBeNull();
    expect(screen.getByRole("searchbox", { name: "Search" })).toHaveValue("books");
    expect(screen.getByRole("combobox", { name: "Level" })).toHaveValue("beginner");
    unmount();
    render(<CatalogueView values={{ q: "welding" }} result={{ status: "ok", data: search([]) }} base="/learning" />);
    expect(screen.getByText("No courses found")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "clear all filters" })).toHaveAttribute("href", "/learning");
  });

  it("pages through results and reports problems plainly", () => {
    const { unmount } = render(
      <CatalogueView values={{ level: "beginner", page: "2" }} result={{ status: "ok", data: search([course()], { meta: { current_page: 2, last_page: 3, total: 30 } }) }} base="/learning" />,
    );
    const pages = screen.getByRole("navigation", { name: "Pages" });
    expect(within(pages).getByRole("link", { name: "Previous page" })).toHaveAttribute("href", "/learning?level=beginner&page=1");
    expect(within(pages).getByRole("link", { name: "Next page" })).toHaveAttribute("href", "/learning?level=beginner&page=3");
    unmount();
    render(<CatalogueView values={{}} result={{ status: "invalid" }} base="/learning" />);
    expect(screen.getByRole("alert")).toHaveTextContent("Some search choices were not valid.");
  });
});

describe("a course page (M8.5)", () => {
  it("shows the outline, never content, and asks signed-out visitors to sign in to enrol (B6, M8.6)", () => {
    render(<CatalogueCoursePage course={page()} base="/learning" where="public-signed-out" />);
    expect(screen.getByRole("heading", { level: 1, name: "Bookkeeping basics" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Sign in to enrol" })).toHaveAttribute("href", "/login?next=%2Fapp%2Flearning%2Fbookkeeping-basics-ab12cd");
    expect(screen.getByRole("link", { name: "Create a free account" })).toHaveAttribute("href", "/register");
    expect(screen.queryByRole("button", { name: /enrol/i })).toBeNull();
    const modules = screen.getByRole("list", { name: "Modules" });
    expect(modules).toHaveTextContent("Module 1: Getting started");
    expect(modules).toHaveTextContent("Why keep books · 2 readings, 1 video");
    expect(screen.getByText("1 module, 1 lesson")).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "About Mwila Phiri Training" })).toBeInTheDocument();
    expect(screen.getByText("Mwila Phiri Training", { selector: "span" })).toBeInTheDocument(); // a trainer has no public page
  });

  it("links an organisation provider to its public page and doesn't invite signed-in people to register (B8)", () => {
    render(
      <CatalogueCoursePage
        course={page({ provider: { name: "Kitwe Skills Trust", kind: "organisation", about: null, organisation_id: "o1" } })}
        base="/app/learning"
        where="app"
      />,
    );
    expect(screen.getByRole("link", { name: "Kitwe Skills Trust" })).toHaveAttribute("href", "/organisations/o1");
    expect(screen.queryByRole("link", { name: "Create a free account" })).toBeNull();
    expect(screen.getByRole("link", { name: "All courses" })).toHaveAttribute("href", "/app/learning");
  });

  it("explains a course that is no longer available (B11)", () => {
    render(<CourseUnavailable base="/learning" />);
    expect(screen.getByRole("heading", { name: "This course isn't available on YTP at the moment." })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Browse the Learning Centre" })).toHaveAttribute("href", "/learning");
  });
});

describe("catalogue helpers", () => {
  it("builds the address and the wording", () => {
    expect(catalogueQuery({ q: " books ", level: "", page: "2", other: "x" })).toBe("?q=books&page=2");
    expect(catalogueQuery({})).toBe("");
    expect(hoursText(1)).toBe("About 1 hour");
    expect(hoursText(1.5)).toBe("About 1.5 hours");
    expect(hoursText(null)).toBeNull();
    expect(itemsText({ file: 1, link: 2 })).toBe("1 file, 2 links");
  });
});
