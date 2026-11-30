import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { ReviewIndicator } from "./review-indicator";

describe("ReviewIndicator (Overview, D-082 item 3)", () => {
  it("shows the unread count and links to the Reviews page", () => {
    render(<ReviewIndicator unseen={3} />);
    expect(screen.getByText("3 new review updates")).toBeInTheDocument();
    const link = screen.getByRole("link", { name: "View your reviews" });
    expect(link).toHaveAttribute("href", "/app/talent/profile/reviews");
  });

  it("uses singular wording for one update", () => {
    render(<ReviewIndicator unseen={1} />);
    expect(screen.getByText("1 new review update")).toBeInTheDocument();
  });

  it("is hidden when nothing is unread or the count is not a positive whole number", () => {
    for (const unseen of [0, -1, 0.5, Number.NaN]) {
      const { container, unmount } = render(<ReviewIndicator unseen={unseen} />);
      expect(container).toBeEmptyDOMElement();
      unmount();
    }
  });

  it("shows only the count, with neutral wording", () => {
    const { container } = render(<ReviewIndicator unseen={2} />);
    expect(container.textContent).toBe("You have 2 new review updates.View your reviews");
    expect(container.textContent).not.toMatch(/IAZ/);
  });
});
