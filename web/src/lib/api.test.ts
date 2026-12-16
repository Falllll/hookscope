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

describe("session and CSRF", () => {
  it("reads the XSRF-TOKEN cookie", async () => {
    const { xsrfToken } = await import("./api");
    expect(xsrfToken("a=1; XSRF-TOKEN=abc%3D%3D; b=2")).toBe("abc==");
    expect(xsrfToken("a=1")).toBeNull();
  });

  it("sends cookies and the CSRF token on state-changing requests", async () => {
    document.cookie = "XSRF-TOKEN=tok%2B1";
    const { createSavedBin } = await import("./api");
    const fetcher = vi.fn<typeof fetch>(async () => Response.json({ data: { id: "b" } }, { status: 201 }));
    await createSavedBin("x", fetcher);
    const [, init] = fetcher.mock.calls[0]!;
    expect(init?.credentials).toBe("include");
    expect((init?.headers as Record<string, string>)["X-XSRF-TOKEN"]).toBe("tok+1");
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });

  it("fetches the CSRF cookie first when it is missing", async () => {
    const { login } = await import("./api");
    const fetcher = vi.fn<typeof fetch>(async (url) =>
      String(url).endsWith("/sanctum/csrf-cookie")
        ? new Response(null, { status: 204 })
        : Response.json({ data: { id: "u", name: "A", email: "a@x.test" } }),
    );
    await login({ email: "a@x.test", password: "pw" }, fetcher);
    expect(String(fetcher.mock.calls[0]![0])).toMatch(/\/sanctum\/csrf-cookie$/);
  });

  it("refreshes the CSRF token once and retries after a 419", async () => {
    document.cookie = "XSRF-TOKEN=stale";
    const { createAnonymousBin } = await import("./api");
    let posts = 0;
    const fetcher = vi.fn<typeof fetch>(async (url) => {
      if (String(url).endsWith("/sanctum/csrf-cookie")) {
        document.cookie = "XSRF-TOKEN=fresh";
        return new Response(null, { status: 204 });
      }
      posts += 1;
      return posts === 1
        ? Response.json({ message: "CSRF token mismatch." }, { status: 419 })
        : Response.json({ data: { id: "b" }, meta: { viewerSecret: "s" } }, { status: 201 });
    });

    await expect(createAnonymousBin(fetcher)).resolves.toMatchObject({ viewerSecret: "s" });
    const tokens = fetcher.mock.calls
      .filter(([url]) => String(url).endsWith("/api/bins/anonymous"))
      .map(([, init]) => (init?.headers as Record<string, string>)["X-XSRF-TOKEN"]);
    expect(tokens).toEqual(["stale", "fresh"]);
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });

  it("retries a 419 only once", async () => {
    document.cookie = "XSRF-TOKEN=t";
    const { createAnonymousBin, ApiError } = await import("./api");
    const fetcher = vi.fn<typeof fetch>(async (url) =>
      String(url).endsWith("/sanctum/csrf-cookie")
        ? new Response(null, { status: 204 })
        : Response.json({ message: "CSRF token mismatch." }, { status: 419 }),
    );

    await expect(createAnonymousBin(fetcher)).rejects.toBeInstanceOf(ApiError);
    expect(fetcher.mock.calls.filter(([url]) => String(url).endsWith("/api/bins/anonymous"))).toHaveLength(2);
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });

  it("maps 401 on /api/user to no user", async () => {
    const { fetchUser } = await import("./api");
    const fetcher = vi.fn(async () => Response.json({ message: "Unauthenticated." }, { status: 401 }));
    await expect(fetchUser(fetcher)).resolves.toBeNull();
  });

  it("keeps validation errors on ApiError", async () => {
    const { login } = await import("./api");
    document.cookie = "XSRF-TOKEN=t";
    const fetcher = vi.fn(async () =>
      Response.json({ message: "Bad", errors: { email: ["These credentials do not match our records."] } }, { status: 422 }),
    );
    await expect(login({ email: "a@x.test", password: "x" }, fetcher)).rejects.toMatchObject({
      status: 422,
      errors: { email: ["These credentials do not match our records."] },
    });
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });
});
