import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { Replay } from "@/lib/api";
import { ReplayPanel } from "./ReplayPanel";

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

const sent: Replay = {
  id: "rp1",
  capturedRequestId: "r",
  targetUrl: "https://hooks.example.com/in",
  status: "sent",
  resolvedIp: "93.184.216.34",
  response: {
    status: 200,
    headers: { "Content-Type": ["text/html"] },
    body: { encoding: "utf8", content: "<img src=x onerror=alert(1)>" },
    truncated: false,
  },
  durationMs: 42,
  error: null,
  createdAt: "2026-12-16T06:00:00Z",
};

const blocked: Replay = {
  ...sent,
  id: "rp2",
  targetUrl: "http://169.254.169.254/latest/meta-data/",
  status: "blocked",
  resolvedIp: null,
  response: null,
  durationMs: null,
  error: "Blocked: 169.254.169.254 resolves to 169.254.169.254, a link-local / cloud metadata (169.254.0.0/16) address.",
};

describe("ReplayPanel", () => {
  it("shows history and renders the target's response as text only", async () => {
    vi.stubGlobal("fetch", vi.fn<typeof fetch>(async () => Response.json({ data: [sent, blocked] })));

    const { container } = render(<ReplayPanel binId="b" requestId="r" viewerSecret="s" replayVersion={0} />);

    const rows = await screen.findAllByRole("button", { expanded: false });
    expect(container.querySelector('[data-replay="blocked"]')).not.toBeNull();
    fireEvent.click(rows[0]!);
    expect(await screen.findByText("<img src=x onerror=alert(1)>")).toBeInTheDocument();
    expect(container.querySelector("img")).toBeNull();
    fireEvent.click(rows[1]!);
    expect(await screen.findByText(/cloud metadata/)).toBeInTheDocument();
  });

  it("queues a replay with the viewer secret and remembers the target", async () => {
    const queued: Replay = { ...sent, id: "rp3", status: "queued", response: null, durationMs: null };
    let posted = false;
    // Like the API: once queued, the replay is part of the history.
    const fetcher = vi.fn<typeof fetch>(async (_url, init) => {
      if (init?.method === "POST") {
        posted = true;
        return Response.json({ data: queued }, { status: 202 });
      }
      return Response.json({ data: posted ? [queued] : [] });
    });
    vi.stubGlobal("fetch", fetcher);

    render(<ReplayPanel binId="b" requestId="r" viewerSecret="s" replayVersion={0} />);
    fireEvent.change(screen.getByLabelText("Target URL"), { target: { value: "https://hooks.example.com/in" } });
    fireEvent.click(screen.getByRole("button", { name: "Replay" }));

    expect(await screen.findByText("Waiting for the worker…")).toBeInTheDocument();
    const post = fetcher.mock.calls.find(([, init]) => init?.method === "POST")!;
    expect(String(post[0])).toMatch(/\/api\/bins\/b\/requests\/r\/replays$/);
    expect(JSON.parse(String(post[1]?.body))).toEqual({ targetUrl: "https://hooks.example.com/in" });
    expect((post[1]?.headers as Record<string, string>)["X-Viewer-Secret"]).toBe("s");
    expect(localStorage.getItem("hookscope.replayTarget")).toBe("https://hooks.example.com/in");
  });

  it("shows the validation message from the API", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn<typeof fetch>(async (_url, init) =>
        init?.method === "POST"
          ? Response.json({ message: "bad", errors: { targetUrl: ["The target url field must be a valid URL."] } }, { status: 422 })
          : Response.json({ data: [] }),
      ),
    );

    render(<ReplayPanel binId="b" requestId="r" viewerSecret={undefined} replayVersion={0} />);
    fireEvent.change(screen.getByLabelText("Target URL"), { target: { value: "https://x.example.com" } });
    fireEvent.click(screen.getByRole("button", { name: "Replay" }));

    await waitFor(() => expect(screen.getByRole("alert")).toHaveTextContent("must be a valid URL"));
  });

  it("does not let a slow first history load wipe a replay queued meanwhile", async () => {
    const queued: Replay = { ...sent, id: "rp4", status: "queued", response: null, durationMs: null };
    let releaseFirst: (response: Response) => void = () => {};
    let gets = 0;
    vi.stubGlobal(
      "fetch",
      vi.fn<typeof fetch>((_url, init) => {
        if (init?.method === "POST") return Promise.resolve(Response.json({ data: queued }, { status: 202 }));
        gets += 1;
        if (gets === 1) return new Promise<Response>((resolve) => (releaseFirst = resolve));
        return Promise.resolve(Response.json({ data: [queued] }));
      }),
    );

    render(<ReplayPanel binId="b" requestId="r" viewerSecret="s" replayVersion={0} />);
    fireEvent.change(screen.getByLabelText("Target URL"), { target: { value: "https://hooks.example.com/in" } });
    fireEvent.click(screen.getByRole("button", { name: "Replay" }));
    expect(await screen.findByText("Waiting for the worker…")).toBeInTheDocument();

    await act(async () => releaseFirst(Response.json({ data: [] })));

    expect(screen.getByText("Waiting for the worker…")).toBeInTheDocument();
  });
});
