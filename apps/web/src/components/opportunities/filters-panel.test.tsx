import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { FiltersPanel } from "./filters-panel";

describe("FiltersPanel (U8)", () => {
  it("starts closed on phones, opens from the Filters button and counts the filters in use", () => {
    render(
      <FiltersPanel active={2}>
        <form aria-label="Search opportunities" />
      </FiltersPanel>,
    );
    const button = screen.getByRole("button", { name: /Filters/ });
    expect(button).toHaveAttribute("aria-expanded", "false");
    expect(button).toHaveTextContent("2 on");
    const panel = document.getElementById("opportunity-filters");
    expect(panel).toHaveClass("hidden", "lg:block");
    fireEvent.click(button);
    expect(button).toHaveAttribute("aria-expanded", "true");
    expect(panel).toHaveClass("block");
    expect(panel).not.toHaveClass("hidden");
  });
});
