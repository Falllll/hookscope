import { describe, expect, it } from "vitest";
import { headerLines, parseHeaderLines } from "./headers";

describe("parseHeaderLines", () => {
  it("parses name: value lines and skips blanks", () => {
    expect(parseHeaderLines("Content-Type: text/plain\n\nX-Hook:  yes ")).toEqual({
      headers: { "Content-Type": "text/plain", "X-Hook": "yes" },
    });
  });

  it("keeps colons inside values", () => {
    expect(parseHeaderLines("Location: https://example.test:8443/x")).toEqual({
      headers: { Location: "https://example.test:8443/x" },
    });
  });

  it("rejects bad names, missing colons and forbidden headers", () => {
    expect(parseHeaderLines("Bad Name: x")).toHaveProperty("error");
    expect(parseHeaderLines("novalue")).toHaveProperty("error");
    expect(parseHeaderLines("Set-Cookie: a=b")).toEqual({ error: '"Set-Cookie" cannot be set on a capture response.' });
  });

  it("round-trips with headerLines", () => {
    const headers = { "Content-Type": "application/json", "X-A": "1" };
    expect(parseHeaderLines(headerLines(headers))).toEqual({ headers });
  });
});
