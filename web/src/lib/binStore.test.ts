import { beforeEach, describe, expect, it } from "vitest";
import { findBin, forgetBin, loadBins, saveBin, type SavedBin } from "./binStore";

const bin = (id: string): SavedBin => ({
  id,
  token: `tok-${id}`,
  captureUrl: `http://localhost:8000/h/tok-${id}`,
  viewerSecret: "secret",
  expiresAt: "2026-12-16T10:00:00Z",
  createdAt: "2026-12-15T10:00:00Z",
});

describe("binStore", () => {
  beforeEach(() => localStorage.clear());

  it("saves newest first and replaces an existing entry", () => {
    saveBin(bin("a"));
    saveBin(bin("b"));
    saveBin(bin("a"));
    expect(loadBins().map((b) => b.id)).toEqual(["a", "b"]);
  });

  it("finds and forgets bins", () => {
    saveBin(bin("a"));
    expect(findBin("a")?.token).toBe("tok-a");
    forgetBin("a");
    expect(findBin("a")).toBeUndefined();
  });

  it("ignores corrupt or foreign data", () => {
    localStorage.setItem("hookscope.bins", "not json");
    expect(loadBins()).toEqual([]);
    localStorage.setItem("hookscope.bins", JSON.stringify([{ id: 1 }, bin("ok")]));
    expect(loadBins().map((b) => b.id)).toEqual(["ok"]);
  });
});
