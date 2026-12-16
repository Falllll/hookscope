import { describe, expect, it } from "vitest";
import { liveLink, liveLinkLabel, shouldPoll } from "./liveLink";

describe("liveLink", () => {
  it("is live only when the socket is subscribed and the API answers", () => {
    expect(liveLink("subscribed", true)).toBe("live");
    expect(liveLink("connecting", true)).toBe("polling");
    expect(liveLink("down", true)).toBe("polling");
    expect(liveLink("disabled", true)).toBe("polling");
  });

  it("is offline when the API is unreachable, whatever the socket says", () => {
    expect(liveLink("subscribed", false)).toBe("offline");
    expect(liveLink("down", false)).toBe("offline");
  });

  it("polls as the fallback whenever the socket is not subscribed", () => {
    expect(shouldPoll("subscribed")).toBe(false);
    expect(shouldPoll("connecting")).toBe(true);
    expect(shouldPoll("down")).toBe(true);
    expect(shouldPoll("disabled")).toBe(true);
  });

  it("labels each state", () => {
    expect(liveLinkLabel("live", "subscribed", 3)).toBe("Live · 3 captured");
    expect(liveLinkLabel("polling", "down", 3)).toBe("Reconnecting · polling every 2 s");
    expect(liveLinkLabel("polling", "disabled", 1)).toBe("Polling every 2 s · 1 captured");
    expect(liveLinkLabel("offline", "down", 0)).toBe("Offline · retrying");
  });
});
