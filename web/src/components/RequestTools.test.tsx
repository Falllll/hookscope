import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { RequestTools, SignatureBadge } from "./RequestTools";

afterEach(() => vi.unstubAllGlobals());

describe("SignatureBadge", () => {
  it("shows too old separately from invalid", () => {
    const base = { scheme: "stripe" as const, valid: false, message: "m", header: "stripe-signature", timestamp: 1 };
    const { rerender } = render(<SignatureBadge check={{ ...base, status: "too_old" }} />);
    expect(screen.getByText("Signature too old")).toBeInTheDocument();
    rerender(<SignatureBadge check={{ ...base, status: "invalid" }} />);
    expect(screen.getByText("Signature invalid")).toBeInTheDocument();
  });
});

describe("RequestTools", () => {
  it("loads the signature verdict with the viewer secret", async () => {
    const fetcher = vi.fn<typeof fetch>(async () =>
      Response.json({
        data: { scheme: "github", status: "valid", valid: true, message: "ok", header: "x-hub-signature-256", timestamp: null },
      }),
    );
    vi.stubGlobal("fetch", fetcher);

    render(<RequestTools binId="b" requestId="r" viewerSecret="s" settingsVersion={0} onConfigure={() => {}} />);

    expect(await screen.findByText("Signature valid")).toBeInTheDocument();
    const [url, init] = fetcher.mock.calls[0]!;
    expect(String(url)).toMatch(/\/api\/bins\/b\/requests\/r\/signature$/);
    expect((init?.headers as Record<string, string>)["X-Viewer-Secret"]).toBe("s");
    expect(screen.getByRole("button", { name: "Copy as cURL" })).toBeInTheDocument();
  });
});
