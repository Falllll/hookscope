import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { BinSettings } from "./BinSettings";

const bin = {
  id: "b",
  token: "t",
  captureUrl: "http://localhost:8000/h/t",
  name: null,
  anonymous: true,
  requestCount: 0,
  lastRequestAt: null,
  expiresAt: "2026-12-17T00:00:00Z",
  createdAt: "2026-12-16T00:00:00Z",
  response: { status: 200, headers: { "Content-Type": "application/json" }, body: '{"ok":true}' },
  signature: { scheme: null, secretSet: false },
};

afterEach(() => {
  vi.unstubAllGlobals();
  document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
});

describe("BinSettings", () => {
  it("saves the response and a write-only signature secret", async () => {
    document.cookie = "XSRF-TOKEN=t";
    const fetcher = vi.fn<typeof fetch>(async (_url, init) =>
      Response.json({ data: init?.method === "PATCH" ? { ...bin, signature: { scheme: "github", secretSet: true } } : bin }),
    );
    vi.stubGlobal("fetch", fetcher);
    const onSaved = vi.fn();

    render(<BinSettings binId="b" viewerSecret="s" onClose={() => {}} onSaved={onSaved} />);
    fireEvent.click(await screen.findByRole("radio", { name: "GitHub" }));
    fireEvent.change(screen.getByPlaceholderText(/webhook secret/), { target: { value: "gh-secret" } });
    fireEvent.click(screen.getByRole("button", { name: "Save settings" }));

    await waitFor(() => expect(onSaved).toHaveBeenCalled());
    const patch = fetcher.mock.calls.find(([, init]) => init?.method === "PATCH")!;
    expect(JSON.parse(String(patch[1]!.body))).toEqual({
      responseStatus: 200,
      responseHeaders: { "Content-Type": "application/json" },
      responseBody: '{"ok":true}',
      signatureScheme: "github",
      signatureSecret: "gh-secret",
    });
  });

  it("blocks forbidden headers before sending", async () => {
    const fetcher = vi.fn<typeof fetch>(async () => Response.json({ data: bin }));
    vi.stubGlobal("fetch", fetcher);

    render(<BinSettings binId="b" viewerSecret="s" onClose={() => {}} onSaved={() => {}} />);
    fireEvent.change(await screen.findByPlaceholderText("Content-Type: application/json"), {
      target: { value: "Set-Cookie: a=b" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Save settings" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("cannot be set");
    expect(fetcher.mock.calls.some(([, init]) => init?.method === "PATCH")).toBe(false);
  });
});
