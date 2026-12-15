"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { ApiError, getRequest, listRequests, type RequestDetail as Detail, type RequestSummary } from "@/lib/api";
import { curlExample } from "@/lib/format";
import { latestSequence, mergeRequests } from "@/lib/requests";
import { useNow } from "@/lib/useNow";
import { useSavedBins } from "@/lib/useSavedBins";
import { CopyButton } from "./CopyButton";
import { RequestDetail } from "./RequestDetail";
import { RequestList } from "./RequestList";

export const POLL_INTERVAL_MS = 2000;

type Feed =
  | { state: "loading" }
  | { state: "live"; lastError: boolean }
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

  if (!saved) {
    return (
      <Centered>
        <h1 className="text-lg font-semibold">This browser has no key for this bin</h1>
        <p className="text-sm text-ink-muted">
          Anonymous bins can only be opened from the browser that created them.
        </p>
        <Link href="/" className="text-sm font-medium text-phosphor underline-offset-4 hover:underline">
          Create a new bin
        </Link>
      </Centered>
    );
  }

  return <LiveBin binId={saved.id} captureUrl={saved.captureUrl} viewerSecret={saved.viewerSecret} expiresAt={saved.expiresAt} />;
}

function LiveBin({
  binId,
  captureUrl,
  viewerSecret,
  expiresAt,
}: {
  binId: string;
  captureUrl: string;
  viewerSecret: string;
  expiresAt: string;
}) {
  const [rows, setRows] = useState<RequestSummary[]>([]);
  const [feed, setFeed] = useState<Feed>({ state: "loading" });
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [freshIds, setFreshIds] = useState<ReadonlySet<string>>(new Set());
  const latest = useRef(0);
  const loadedOnce = useRef(false);

  useEffect(() => {
    let stopped = false;
    let timer: number | undefined;

    async function poll() {
      try {
        const incoming = await listRequests(binId, viewerSecret, latest.current);
        if (stopped) return;
        if (incoming.length > 0) {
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
        }
        loadedOnce.current = true;
        setFeed({ state: "live", lastError: false });
      } catch (caught) {
        if (stopped) return;
        if (caught instanceof ApiError && caught.status === 404) {
          setFeed({ state: "gone" });
          return;
        }
        setFeed({ state: "live", lastError: true });
      }
      timer = window.setTimeout(poll, POLL_INTERVAL_MS);
    }

    void poll();
    return () => {
      stopped = true;
      window.clearTimeout(timer);
    };
  }, [binId, viewerSecret]);

  const now = useNow();
  const expired = now !== null && new Date(expiresAt).getTime() <= now;

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="flex flex-wrap items-center gap-x-6 gap-y-3 border-b border-trace px-6 py-4">
        <div className="flex min-w-0 flex-1 items-center gap-3">
          <span className="text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint">Capture URL</span>
          <code className="truncate font-mono text-sm text-ink" title={captureUrl}>
            {captureUrl}
          </code>
          <CopyButton value={captureUrl} />
        </div>
        <FeedStatus feed={feed} expired={expired} count={rows.length} />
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
            Point a webhook at the capture URL, or send one yourself. It shows up here within a couple of seconds.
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
              <DetailPane key={selectedId} binId={binId} requestId={selectedId} viewerSecret={viewerSecret} />
            ) : (
              <Centered><p className="text-sm text-ink-faint">Select a request.</p></Centered>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

function FeedStatus({ feed, expired, count }: { feed: Feed; expired: boolean; count: number }) {
  if (expired) {
    return <span className="text-xs font-medium text-amber">Expired: new requests get 410</span>;
  }
  const reconnecting = feed.state === "live" && feed.lastError;
  return (
    <span role="status" className="flex items-center gap-2 text-xs text-ink-muted">
      <span
        aria-hidden
        className={`h-2 w-2 rounded-full ${reconnecting ? "bg-amber" : feed.state === "live" ? "bg-phosphor" : "bg-ink-faint"}`}
      />
      {reconnecting ? "API unreachable, retrying" : `Listening · ${count} captured`}
    </span>
  );
}

function DetailPane({ binId, requestId, viewerSecret }: { binId: string; requestId: string; viewerSecret: string }) {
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
  return <RequestDetail detail={detail} />;
}
