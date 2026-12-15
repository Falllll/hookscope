import { describe, expect, it, vi } from "vitest";
import { apiUrl, fetchHealth, getBin, isHealth, listRequests } from "./api";

describe("apiUrl", () => {
  it("joins base and path with exactly one slash", () => {
    expect(apiUrl("/api/health", "http://api.test/")).toBe("http://api.test/api/health");
    expect(apiUrl("api/health", "http://api.test")).toBe("http://api.test/api/health");
  });

  it("falls back to localhost when no base is configured", () => {
    expect(apiUrl("/api/health", "")).toBe("http://localhost:8000/api/health");
  });
});

describe("isHealth", () => {
  it("accepts the api health shape only", () => {
    expect(isHealth({ ok: true, database: true })).toBe(true);
    expect(isHealth({ ok: "yes" })).toBe(false);
    expect(isHealth(null)).toBe(false);
  });
});

describe("fetchHealth", () => {
  it("returns the parsed health payload", async () => {
    const fetcher = vi.fn(async () => Response.json({ ok: true, database: true }));
    await expect(fetchHealth(fetcher)).resolves.toEqual({ ok: true, database: true });
  });

  it("rejects an unexpected payload", async () => {
    const fetcher = vi.fn(async () => Response.json({ status: "fine" }));
    await expect(fetchHealth(fetcher)).rejects.toThrow("Unexpected health response");
  });
});

describe("viewer requests", () => {
  it("sends the viewer secret and the after cursor", async () => {
    const fetcher = vi.fn<typeof fetch>(async () => Response.json({ data: [] }));
    await listRequests("bin-1", "s3cret", 4, fetcher);
    const [url, init] = fetcher.mock.calls[0]!;
    expect(String(url)).toMatch(/\/api\/bins\/bin-1\/requests\?after=4$/);
    expect((init?.headers as Record<string, string>)["X-Viewer-Secret"]).toBe("s3cret");
  });

  it("throws ApiError with the status on failure", async () => {
    const fetcher = vi.fn(async () => Response.json({ message: "Not Found." }, { status: 404 }));
    await expect(getBin("x", "y", fetcher)).rejects.toMatchObject({ status: 404, message: "Not Found." });
  });
});
