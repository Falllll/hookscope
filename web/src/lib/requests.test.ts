import { describe, expect, it } from "vitest";
import type { RequestSummary } from "./api";
import { latestSequence, mergeRequests } from "./requests";

const row = (sequence: number): RequestSummary => ({
  id: `id-${sequence}`,
  sequence,
  method: "POST",
  path: "/",
  contentType: null,
  bodySize: 0,
  ip: null,
  receivedAt: "2026-12-15T10:00:00Z",
});

describe("mergeRequests", () => {
  it("adds new rows newest first without duplicates", () => {
    const merged = mergeRequests([row(2), row(1)], [row(3), row(2)]);
    expect(merged.map((r) => r.sequence)).toEqual([3, 2, 1]);
  });

  it("returns the same array when nothing is new", () => {
    const current = [row(1)];
    expect(mergeRequests(current, [])).toBe(current);
  });
});

describe("latestSequence", () => {
  it("is 0 for an empty list", () => {
    expect(latestSequence([])).toBe(0);
    expect(latestSequence([row(4), row(9), row(2)])).toBe(9);
  });
});
