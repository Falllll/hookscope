import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { RequestDetail as Detail } from "@/lib/api";
import { RequestDetail } from "./RequestDetail";

const detail = (overrides: Partial<Detail> = {}): Detail => ({
  id: "r1",
  sequence: 3,
  method: "POST",
  path: "/stripe",
  contentType: "application/json",
  bodySize: 7,
  ip: "203.0.113.7",
  receivedAt: "2026-12-15T10:00:00.123Z",
  query: { attempt: "1" },
  headers: { "x-github-event": ["push"] },
  body: { encoding: "utf8", content: '{"a":1}' },
  ...overrides,
});

describe("RequestDetail", () => {
  it("shows pretty json by default and raw on demand", () => {
    render(<RequestDetail detail={detail()} />);
    expect(screen.getByTestId("body").textContent).toBe('{\n  "a": 1\n}');
    fireEvent.click(screen.getByRole("button", { name: "raw" }));
    expect(screen.getByTestId("body").textContent).toBe('{"a":1}');
  });

  it("renders captured html as inert text", () => {
    const payload = '<img src=x onerror="window.__pwned=1"><script>window.__pwned=1</script>';
    const { container } = render(
      <RequestDetail
        detail={detail({
          contentType: "text/html",
          body: { encoding: "utf8", content: payload },
          headers: { "x-evil": ["<b>bold</b>"] },
        })}
      />,
    );

    expect(screen.getByTestId("body").textContent).toBe(payload);
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("script")).toBeNull();
    expect(container.querySelector("b")).toBeNull();
    expect(screen.getByText("<b>bold</b>")).toBeInTheDocument();
  });

  it("lists headers and query parameters", () => {
    render(<RequestDetail detail={detail()} />);
    expect(screen.getByRole("table", { name: "Request headers" })).toHaveTextContent("x-github-eventpush");
    expect(screen.getByRole("table", { name: "Query parameters" })).toHaveTextContent("attempt1");
  });

  it("offers a download for binary bodies", () => {
    render(<RequestDetail detail={detail({ contentType: null, body: { encoding: "base64", content: "AP8=" } })} />);
    expect(screen.getByText(/Binary body/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Download" })).toBeInTheDocument();
  });
});
