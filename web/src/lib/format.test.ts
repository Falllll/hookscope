import { describe, expect, it } from "vitest";
import { curlExample, describeBody, formatBytes, formatClock, sequenceLabel } from "./format";

describe("sequenceLabel", () => {
  it("pads to four digits like a capture frame number", () => {
    expect(sequenceLabel(7)).toBe("#0007");
    expect(sequenceLabel(12345)).toBe("#12345");
  });
});

describe("formatBytes", () => {
  it("uses B, KB and MB", () => {
    expect(formatBytes(0)).toBe("0 B");
    expect(formatBytes(1536)).toBe("1.5 KB");
    expect(formatBytes(1024 * 1024)).toBe("1.00 MB");
  });
});

describe("formatClock", () => {
  it("shows local time with milliseconds", () => {
    expect(formatClock("2026-12-15T10:00:00.123456Z", "UTC")).toBe("10:00:00.123");
  });
});

describe("describeBody", () => {
  it("pretty prints json", () => {
    expect(describeBody({ encoding: "utf8", content: '{"a":1}' }, "application/json")).toEqual({
      kind: "json",
      text: '{\n  "a": 1\n}',
    });
  });

  it("falls back to text when json is invalid", () => {
    expect(describeBody({ encoding: "utf8", content: "{oops" }, "application/json").kind).toBe("text");
  });

  it("lists form fields", () => {
    expect(describeBody({ encoding: "utf8", content: "a=1&b=two+words" }, "application/x-www-form-urlencoded")).toEqual({
      kind: "form",
      text: "a = 1\nb = two words",
    });
  });

  it("keeps html as plain text", () => {
    const html = '<img src=x onerror="alert(1)">';
    expect(describeBody({ encoding: "utf8", content: html }, "text/html")).toEqual({ kind: "text", text: html });
  });

  it("marks base64 and empty bodies", () => {
    expect(describeBody({ encoding: "base64", content: "AP8=" }, null).kind).toBe("binary");
    expect(describeBody({ encoding: "utf8", content: "" }, null).kind).toBe("empty");
  });
});

describe("curlExample", () => {
  it("targets the capture url", () => {
    expect(curlExample("http://localhost:8000/h/abc")).toContain("'http://localhost:8000/h/abc/demo'");
  });
});
