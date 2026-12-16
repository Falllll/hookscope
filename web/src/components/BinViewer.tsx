"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError, clearRequests, getBin, getRequest, listRequests, type Bin, type RequestDetail as Detail, type RequestSummary } from "@/lib/api";
import { curlExample } from "@/lib/format";
import { connectBinSocket, socketConfig } from "@/lib/binSocket";
import { liveLink, liveLinkLabel, shouldPoll, type SocketStatus } from "@/lib/liveLink";
import { latestSequence, mergeRequests } from "@/lib/requests";
import { useNow } from "@/lib/useNow";
import { useSavedBins } from "@/lib/useSavedBins";
import { useUser } from "@/lib/useUser";
import { BinSettings } from "./BinSettings";
import { ClaimButton } from "./ClaimButton";
import { CopyButton } from "./CopyButton";
import { RequestDetail } from "./RequestDetail";
import { RequestList } from "./RequestList";
import { ReplayPanel } from "./ReplayPanel";
import { RequestTools } from "./RequestTools";

export const POLL_INTERVAL_MS = 2000;

type Feed =
  | { state: "loading" }
  | { state: "ready"; apiReachable: boolean }
  | { state: "gone" };

function Centered({ children }: { children: React.ReactNode }) {
  return <div className="mx-auto flex max-w-md flex-1 flex-col justify-center gap-4 px-6 py-16">{children}</div>;
}

export function BinViewer({ binId }: { binId: string }) {
  const bins = useSavedBins();

  if (bins === null) {
    return <Centered><p className="text-sm text-ink-faint">Opening bin…</p></Centered>;
  }

  const saved = bins.find((bin) => bin.id === binId);

  // Anonymous bin created in this browser: open it with the stored viewer secret.
  if (saved) {
    return <LiveBin binId={saved.id} captureUrl={saved.captureUrl} viewerSecret={saved.viewerSecret} expiresAt={saved.expiresAt} />;
  }

  // Otherwise it may be a saved bin owned by the signed-in user (session cookie).
  return <OwnedBin binId={binId} />;
}

function OwnedBin({ binId }: { binId: string }) {
  const user = useUser();
  const [bin, setBin] = useState<Bin | null | "missing">(null);

  useEffect(() => {
    if (user === undefined) return;
    let cancelled = false;
    getBin(binId, undefined)
      .then((loaded) => {
        if (!cancelled) setBin(loaded);
      })
      .catch(() => {
        if (!cancelled) setBin("missing");
      });
    return () => {
      cancelled = true;
    };
  }, [binId, user]);

  if (bin === null) {
    return <Centered><p className="text-sm text-ink-faint">Opening bin…</p></Centered>;
  }

  if (bin === "missing") {
    return (
      <Centered>
        <h1 className="text-lg font-semibold">This bin is not available here</h1>
        <p className="text-sm text-ink-muted">
          Anonymous bins open only in the browser that created them. Saved bins open for their owner
          {user ? "." : " after signing in."}
        </p>
        <div className="flex gap-4">
          {!user && (
            <Link href="/login" className="text-sm font-medium text-phosphor underline-offset-4 hover:underline">
              Sign in
            </Link>
          )}
          <Link href="/" className="text-sm font-medium text-phosphor underline-offset-4 hover:underline">
            Create a new bin
          </Link>
        </div>
      </Centered>
    );
  }

  return <LiveBin binId={bin.id} captureUrl={bin.captureUrl} expiresAt={bin.expiresAt} name={bin.name} />;
}

function LiveBin({
  binId,
  captureUrl,
  viewerSecret,
  expiresAt,
  name,
}: {
  binId: string;
  captureUrl: string;
  /** Anonymous bins only; saved bins are opened with the owner's session. */
  viewerSecret?: string;
  expiresAt: string;
  name?: string | null;
}) {
  const user = useUser();
  const [settingsOpen, setSettingsOpen] = useState(false);
  const [settingsVersion, setSettingsVersion] = useState(0);
  const [replayVersions, setReplayVersions] = useState<Record<string, number>>({});
  const [clearing, setClearing] = useState<"idle" | "confirm" | "busy">("idle");
  const [rows, setRows] = useState<RequestSummary[]>([]);
  const [feed, setFeed] = useState<Feed>({ state: "loading" });
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [freshIds, setFreshIds] = useState<ReadonlySet<string>>(new Set());
  const latest = useRef(0);
  const loadedOnce = useRef(false);
  const [socket, setSocket] = useState<SocketStatus>(() => (socketConfig() ? "connecting" : "disabled"));

  const addRows = useCallback((incoming: RequestSummary[]) => {
    if (incoming.length === 0) return;
    setRows((current) => {
      const merged = mergeRequests(current, incoming);
      latest.current = latestSequence(merged);
      return merged;
    });
    if (loadedOnce.current) {
      setFreshIds(new Set(incoming.map((row) => row.id)));
    }
    // Open the newest request when nothing is selected yet (first load or first arrival).
    setSelectedId((current) => current ?? incoming[0]?.id ?? null);
  }, []);

  // Primary path: Reverb pushes RequestCaptured summaries on private-bin.{id}.
  useEffect(() => {
    const config = socketConfig();
    if (!config) return;
    return connectBinSocket({
      config,
      binId,
      viewerSecret,
      onRequest: (row) => addRows([row]),
      onReplayFinished: (requestId) =>
        setReplayVersions((current) => ({ ...current, [requestId]: (current[requestId] ?? 0) + 1 })),
      onStatus: setSocket,
    });
  }, [binId, viewerSecret, addRows]);

  // Fallback path: poll every 2 s while the socket is not subscribed. When the socket
  // (re)subscribes, one catch-up fetch fills any gap, then polling stops.
  const polling = shouldPoll(socket);
  useEffect(() => {
    let stopped = false;
    let timer: number | undefined;

    async function fetchNewer() {
      try {
        const incoming = await listRequests(binId, viewerSecret, latest.current);
        if (stopped) return;
        addRows(incoming);
        loadedOnce.current = true;
        setFeed({ state: "ready", apiReachable: true });
      } catch (caught) {
        if (stopped) return;
        if (caught instanceof ApiError && caught.status === 404) {
          setFeed({ state: "gone" });
          return;
        }
        setFeed((current) => (current.state === "gone" ? current : { state: "ready", apiReachable: false }));
      }
      if (polling) timer = window.setTimeout(fetchNewer, POLL_INTERVAL_MS);
    }

    void fetchNewer();
    return () => {
      stopped = true;
      window.clearTimeout(timer);
    };
  }, [binId, viewerSecret, polling, addRows]);

  async function clearAll() {
    if (clearing !== "confirm") {
      setClearing("confirm");
      return;
    }
    setClearing("busy");
    try {
      await clearRequests(binId, viewerSecret);
      setRows([]);
      setSelectedId(null);
    } finally {
      setClearing("idle");
    }
  }

  const now = useNow();
  const expired = now !== null && new Date(expiresAt).getTime() <= now;

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="flex flex-wrap items-center gap-x-6 gap-y-3 border-b border-trace px-6 py-4">
        <div className="flex min-w-0 flex-1 items-center gap-3">
          {name && <span className="max-w-48 truncate text-sm font-medium text-ink">{name}</span>}
          <span className="text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint">Capture URL</span>
          <code className="truncate font-mono text-sm text-ink" title={captureUrl}>
            {captureUrl}
          </code>
          <CopyButton value={captureUrl} />
        </div>
        <div className="flex items-center gap-2">
          {rows.length > 0 && (
            <button
              type="button"
              onClick={clearAll}
              onBlur={() => setClearing((current) => (current === "confirm" ? "idle" : current))}
              disabled={clearing === "busy"}
              className={`h-7 rounded border px-2.5 text-xs font-medium transition-[color,border-color,transform] duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] ${
                clearing === "confirm" ? "border-fault/60 text-fault" : "border-trace-strong text-ink-muted hover:text-ink"
              }`}
            >
              {clearing === "confirm" ? `Clear ${rows.length}? Click again` : clearing === "busy" ? "Clearing…" : "Clear all"}
            </button>
          )}
          <button
            type="button"
            onClick={() => setSettingsOpen(true)}
            aria-expanded={settingsOpen}
            className="h-7 rounded border border-trace-strong px-2.5 text-xs font-medium text-ink-muted transition-[color,transform] duration-150 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97]"
          >
            Settings
          </button>
          {viewerSecret && user && <ClaimButton binId={binId} viewerSecret={viewerSecret} />}
        </div>
        <FeedStatus feed={feed} socket={socket} expired={expired} count={rows.length} />
      </div>

      {feed.state === "gone" ? (
        <Centered>
          <h1 className="text-lg font-semibold">Bin not found</h1>
          <p className="text-sm text-ink-muted">It may have expired and been removed.</p>
          <Link href="/" className="text-sm font-medium text-phosphor underline-offset-4 hover:underline">
            Create a new bin
          </Link>
        </Centered>
      ) : feed.state === "loading" ? (
        <Centered><p className="text-sm text-ink-faint">Loading requests…</p></Centered>
      ) : rows.length === 0 ? (
        <Centered>
          <h1 className="text-lg font-semibold">Waiting for the first request</h1>
          <p className="text-sm text-ink-muted">
            Point a webhook at the capture URL, or send one yourself. It shows up here the moment it lands.
          </p>
          <div className="flex items-start gap-3 rounded-md border border-trace bg-bench-inset p-3">
            <code className="flex-1 font-mono text-xs leading-relaxed break-all text-ink">{curlExample(captureUrl)}</code>
            <CopyButton value={curlExample(captureUrl)} />
          </div>
        </Centered>
      ) : (
        <div className="grid min-h-0 flex-1 grid-cols-1 md:grid-cols-[22rem_1fr]">
          <div className="min-h-0 overflow-y-auto border-b border-trace md:border-r md:border-b-0">
            <RequestList rows={rows} selectedId={selectedId} freshIds={freshIds} onSelect={setSelectedId} />
          </div>
          <div className="min-h-0 overflow-y-auto">
            {selectedId ? (
              <DetailPane
                key={selectedId}
                binId={binId}
                requestId={selectedId}
                viewerSecret={viewerSecret}
                settingsVersion={settingsVersion}
                replayVersion={replayVersions[selectedId] ?? 0}
                onConfigure={() => setSettingsOpen(true)}
              />
            ) : (
              <Centered><p className="text-sm text-ink-faint">Select a request.</p></Centered>
            )}
          </div>
        </div>
      )}
      {settingsOpen && (
        <BinSettings
          binId={binId}
          viewerSecret={viewerSecret}
          onClose={() => setSettingsOpen(false)}
          onSaved={() => setSettingsVersion((version) => version + 1)}
        />
      )}
    </div>
  );
}

const LINK_DOT = {
  live: "bg-phosphor",
  polling: "bg-amber animate-pulse motion-reduce:animate-none",
  offline: "bg-fault",
} as const;

function FeedStatus({ feed, socket, expired, count }: { feed: Feed; socket: SocketStatus; expired: boolean; count: number }) {
  if (expired) {
    return <span className="text-xs font-medium text-amber">Expired: new requests get 410</span>;
  }
  if (feed.state !== "ready") {
    return (
      <span role="status" className="flex items-center gap-2 text-xs text-ink-faint">
        <span aria-hidden className="h-2 w-2 rounded-full bg-ink-faint" />
        Connecting
      </span>
    );
  }
  const link = liveLink(socket, feed.apiReachable);
  return (
    <span role="status" data-link={link} className="flex items-center gap-2 text-xs text-ink-muted tabular-nums">
      <span aria-hidden className={`h-2 w-2 rounded-full ${LINK_DOT[link]}`} />
      {liveLinkLabel(link, socket, count)}
    </span>
  );
}

function DetailPane({
  binId,
  requestId,
  viewerSecret,
  settingsVersion,
  replayVersion,
  onConfigure,
}: {
  binId: string;
  requestId: string;
  viewerSecret: string | undefined;
  settingsVersion: number;
  replayVersion: number;
  onConfigure: () => void;
}) {
  const [detail, setDetail] = useState<Detail | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let cancelled = false;
    getRequest(binId, requestId, viewerSecret)
      .then((loaded) => {
        if (!cancelled) setDetail(loaded);
      })
      .catch(() => {
        if (!cancelled) setFailed(true);
      });
    return () => {
      cancelled = true;
    };
  }, [binId, requestId, viewerSecret]);

  if (failed) return <Centered><p role="alert" className="text-sm text-fault">Could not load this request.</p></Centered>;
  if (!detail) return <Centered><p className="text-sm text-ink-faint">Loading request…</p></Centered>;
  return (
    <RequestDetail
      detail={detail}
      replay={<ReplayPanel binId={binId} requestId={requestId} viewerSecret={viewerSecret} replayVersion={replayVersion} />}
      tools={
        <RequestTools
          binId={binId}
          requestId={requestId}
          viewerSecret={viewerSecret}
          settingsVersion={settingsVersion}
          onConfigure={onConfigure}
        />
      }
    />
  );
}
