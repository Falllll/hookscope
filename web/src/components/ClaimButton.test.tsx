import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { loadBins, saveBin } from "@/lib/binStore";
import { ClaimButton } from "./ClaimButton";

const bin = {
  id: "bin-1",
  token: "tok",
  captureUrl: "http://localhost:8000/h/tok",
  viewerSecret: "s3cret",
  expiresAt: "2026-12-17T00:00:00Z",
  createdAt: "2026-12-16T00:00:00Z",
};

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

describe("ClaimButton", () => {
  it("claims with the viewer secret header and forgets the local secret", async () => {
    saveBin(bin);
    document.cookie = "XSRF-TOKEN=t";
    const fetcher = vi.fn<typeof fetch>(async () => Response.json({ data: { id: "bin-1" } }));
    vi.stubGlobal("fetch", fetcher);

    render(<ClaimButton binId="bin-1" viewerSecret="s3cret" />);
    fireEvent.click(screen.getByRole("button", { name: "Save to my bins" }));

    await waitFor(() => expect(loadBins()).toEqual([]));
    const [url, init] = fetcher.mock.calls[0]!;
    expect(String(url)).toMatch(/\/api\/bins\/bin-1\/claim$/);
    expect((init?.headers as Record<string, string>)["X-Viewer-Secret"]).toBe("s3cret");
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });

  it("shows the bin cap message and keeps the secret", async () => {
    saveBin(bin);
    document.cookie = "XSRF-TOKEN=t";
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => Response.json({ message: "x", errors: { bins: ["You can keep at most 20 bins."] } }, { status: 422 })),
    );

    render(<ClaimButton binId="bin-1" viewerSecret="s3cret" />);
    fireEvent.click(screen.getByRole("button", { name: "Save to my bins" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("You can keep at most 20 bins.");
    expect(loadBins()).toHaveLength(1);
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });
});
