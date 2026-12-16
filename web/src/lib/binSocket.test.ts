import { describe, expect, it } from "vitest";
import { isRequestSummary, replayFinishedRequestId, socketConfig } from "./binSocket";

describe("socketConfig", () => {
  it("is null without an app key, so the viewer falls back to polling", () => {
    expect(socketConfig({})).toBeNull();
    expect(socketConfig({ NEXT_PUBLIC_REVERB_APP_KEY: "  " })).toBeNull();
  });

  it("reads host, port and scheme with local defaults", () => {
    expect(socketConfig({ NEXT_PUBLIC_REVERB_APP_KEY: "k" })).toEqual({
      key: "k",
      host: "localhost",
      port: 8080,
      scheme: "http",
    });
    expect(
      socketConfig({
        NEXT_PUBLIC_REVERB_APP_KEY: "k",
        NEXT_PUBLIC_REVERB_HOST: "ws.example.test",
        NEXT_PUBLIC_REVERB_PORT: "443",
        NEXT_PUBLIC_REVERB_SCHEME: "https",
      }),
    ).toEqual({ key: "k", host: "ws.example.test", port: 443, scheme: "https" });
  });
});

describe("isRequestSummary", () => {
  it("accepts the RequestCaptured summary and rejects anything else", () => {
    expect(
      isRequestSummary({
        id: "a",
        sequence: 1,
        method: "POST",
        path: "/",
        contentType: null,
        bodySize: 0,
        ip: null,
        receivedAt: "2026-12-16T00:00:00Z",
      }),
    ).toBe(true);
    expect(isRequestSummary({ id: "a" })).toBe(false);
    expect(isRequestSummary(null)).toBe(false);
  });

  it("reads the request id from ReplayFinished and ignores anything else", () => {
    expect(replayFinishedRequestId({ replay: { id: "x", capturedRequestId: "r1", status: "sent" } })).toBe("r1");
    expect(replayFinishedRequestId({ replay: { capturedRequestId: 5 } })).toBeNull();
    expect(replayFinishedRequestId(null)).toBeNull();
    expect(replayFinishedRequestId("r1")).toBeNull();
  });
});
