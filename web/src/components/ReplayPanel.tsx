"use client";

import { useEffect, useState, type FormEvent } from "react";
import { ApiError, listReplays, replayRequest, type Replay } from "@/lib/api";
import { formatClock } from "@/lib/format";

const TARGET_KEY = "hookscope.replayTarget";

const STATUS: Record<Replay["status"], { label: string; tone: string }> = {
  queued: { label: "queued", tone: "text-ink-faint" },
  sent: { label: "sent", tone: "text-phosphor" },
  failed: { label: "failed", tone: "text-fault" },
  blocked: { label: "blocked", tone: "text-amber" },
};

function responseTone(status: number): string {
  if (status >= 500) return "text-fault";
  if (status >= 400) return "text-amber";
  return "text-ink";
}

/**
 * Replay this request to a target URL. The API answers 202 at once; the result
 * arrives through ReplayFinished on the socket, with polling while anything is queued.
 * Everything shown from the target's response is text only.
 */
export function ReplayPanel({
  binId,
  requestId,
  viewerSecret,
  replayVersion,
}: {
  binId: string;
  requestId: string;
  viewerSecret: string | undefined;
  replayVersion: number;
}) {
  const [replays, setReplays] = useState<Replay[]>([]);
  const [target, setTarget] = useState(() => (typeof window === "undefined" ? "" : (localStorage.getItem(TARGET_KEY) ?? "")));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(null);
  const pending = replays.some((replay) => replay.status === "queued");

  useEffect(() => {
    let cancelled = false;
    let timer: number | undefined;
    async function load() {
      try {
        const loaded = await listReplays(binId, requestId, viewerSecret);
        // Queuing a replay flips `pending`, which re-runs this effect and cancels an older load,
        // so a slow first response can never wipe the replay just queued.
        if (cancelled) return;
        setReplays(loaded);
        // Fallback when the socket is down: keep checking while a replay is queued.
        if (loaded.some((replay) => replay.status === "queued")) timer = window.setTimeout(load, 1500);
      } catch {
        // History is secondary; the form still works.
      }
    }
    void load();
    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [binId, requestId, viewerSecret, replayVersion, pending]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const queued = await replayRequest(binId, requestId, viewerSecret, target.trim());
      localStorage.setItem(TARGET_KEY, target.trim());
      setReplays((current) => [queued, ...current]);
      setOpenId(queued.id);
    } catch (caught) {
      setError(
        caught instanceof ApiError && caught.status === 422
          ? (Object.values(caught.errors)[0]?.[0] ?? "Enter an http or https URL.")
          : caught instanceof ApiError && caught.status === 429
            ? "Too many replays. Wait a minute."
            : "Could not queue the replay.",
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="flex flex-col gap-3" aria-label="Replay">
      <h3 className="text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint">Replay</h3>
      <form onSubmit={submit} className="flex gap-2">
        <input
          type="url"
          required
          value={target}
          onChange={(event) => setTarget(event.target.value)}
          placeholder="https://your-server.example/webhooks"
          aria-label="Target URL"
          spellCheck={false}
          className="h-9 min-w-0 flex-1 rounded-md border border-trace-strong bg-bench-inset px-3 font-mono text-[13px] text-ink placeholder:text-ink-faint focus-visible:border-phosphor focus-visible:outline-none"
        />
        <button
          type="submit"
          disabled={busy}
          className="h-9 shrink-0 rounded-md border border-phosphor/50 px-4 text-xs font-semibold text-phosphor transition-[background-color,transform] duration-150 hover:bg-phosphor/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-wait disabled:opacity-60"
        >
          {busy ? "Queuing…" : "Replay"}
        </button>
      </form>
      <p className="text-[11px] text-ink-faint">
        Same method, headers and raw body. Private, loopback and cloud-metadata addresses are refused; redirects are not
        followed.
      </p>
      {error && (
        <p role="alert" className="text-xs text-fault">
          {error}
        </p>
      )}
      {replays.length > 0 && (
        <ul className="divide-y divide-trace rounded-md border border-trace" aria-label="Replay history">
          {replays.map((replay) => {
            const open = openId === replay.id;
            return (
              <li key={replay.id} data-replay={replay.status}>
                <button
                  type="button"
                  onClick={() => setOpenId(open ? null : replay.id)}
                  aria-expanded={open}
                  className="flex w-full items-center gap-3 px-3 py-2 text-left font-mono text-xs transition-colors duration-150 hover:bg-bench-raised focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-phosphor"
                >
                  <span className={`w-14 shrink-0 ${STATUS[replay.status].tone}`}>{STATUS[replay.status].label}</span>
                  <span className={`w-8 shrink-0 tabular-nums ${replay.response ? responseTone(replay.response.status) : "text-ink-faint"}`}>
                    {replay.response?.status ?? "—"}
                  </span>
                  <span className="min-w-0 flex-1 truncate text-ink-muted">{replay.targetUrl}</span>
                  <span className="shrink-0 tabular-nums text-ink-faint">
                    {replay.durationMs !== null ? `${replay.durationMs} ms` : formatClock(replay.createdAt)}
                  </span>
                </button>
                {open && (
                  <div className="flex flex-col gap-2 border-t border-trace bg-bench-inset px-3 py-3 font-mono text-xs">
                    {replay.error && <p className={replay.status === "blocked" ? "text-amber" : "text-fault"}>{replay.error}</p>}
                    {replay.resolvedIp && <p className="text-ink-faint">connected to {replay.resolvedIp}</p>}
                    {replay.response && (
                      <>
                        <ul className="text-ink-muted">
                          {Object.entries(replay.response.headers).flatMap(([name, values]) =>
                            values.map((value, index) => (
                              <li key={`${name}-${index}`} className="break-all">
                                <span className="text-ink-faint">{name}:</span> {value}
                              </li>
                            )),
                          )}
                        </ul>
                        <pre className="max-h-64 overflow-auto whitespace-pre-wrap break-all text-ink">
                          {replay.response.body.encoding === "base64"
                            ? `(binary, base64)\n${replay.response.body.content}`
                            : replay.response.body.content || "(empty body)"}
                        </pre>
                        {replay.response.truncated && <p className="text-amber">Response cut at 64 KB.</p>}
                      </>
                    )}
                    {replay.status === "queued" && <p className="text-ink-faint">Waiting for the worker…</p>}
                  </div>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
