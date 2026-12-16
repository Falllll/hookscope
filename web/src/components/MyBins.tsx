"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { ApiError, createSavedBin, deleteBin, listMyBins, type Bin } from "@/lib/api";
import { useNow } from "@/lib/useNow";
import { useUser } from "@/lib/useUser";

const MAX_BINS = 20;

export function MyBins() {
  const user = useUser();
  const router = useRouter();
  const now = useNow();
  const [bins, setBins] = useState<Bin[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    listMyBins()
      .then((loaded) => {
        setBins(loaded);
        setFailed(false);
      })
      .catch(() => setFailed(true));
  }, []);

  useEffect(() => {
    if (user === null) router.replace("/login");
    if (user) load();
  }, [user, router, load]);

  async function create(name: string) {
    setBusy(true);
    setError(null);
    try {
      const bin = await createSavedBin(name.trim() === "" ? null : name.trim());
      router.push(`/bins/${bin.id}`);
    } catch (caught) {
      setBusy(false);
      setError(caught instanceof ApiError ? (Object.values(caught.errors)[0]?.[0] ?? caught.message) : "Could not create the bin.");
    }
  }

  async function remove(bin: Bin) {
    setError(null);
    try {
      await deleteBin(bin.id);
      setBins((current) => current?.filter((row) => row.id !== bin.id) ?? null);
    } catch {
      setError("Could not delete the bin.");
    }
  }

  if (user === undefined || (user && bins === null && !failed)) {
    return <p className="text-sm text-ink-faint">Loading your bins…</p>;
  }
  if (failed) {
    return (
      <p role="alert" className="text-sm text-fault">
        Could not load your bins.
      </p>
    );
  }
  if (!bins) return null;

  const full = bins.length >= MAX_BINS;

  return (
    <div className="flex flex-col gap-8">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-[22px] font-semibold tracking-tight">My bins</h1>
          <p className="text-sm text-ink-muted tabular-nums">
            {bins.length} of {MAX_BINS} · each lives 7 days after its last request
          </p>
        </div>
        <form
          className="flex items-center gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            void create(String(new FormData(event.currentTarget).get("name") ?? ""));
          }}
        >
          <input
            name="name"
            maxLength={80}
            placeholder="Name (optional)"
            aria-label="New bin name"
            className="h-10 w-48 rounded-md border border-trace-strong bg-bench-inset px-3 text-sm text-ink placeholder:text-ink-faint focus-visible:border-phosphor focus-visible:outline-none"
          />
          <button
            type="submit"
            disabled={busy || full}
            className="h-10 rounded-md bg-phosphor px-4 text-sm font-semibold text-bench transition-[opacity,transform] duration-150 hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50"
          >
            {busy ? "Creating…" : "New saved bin"}
          </button>
        </form>
      </div>
      {error && (
        <p role="alert" className="text-sm text-fault">
          {error}
        </p>
      )}
      {bins.length === 0 ? (
        <div className="rounded-lg border border-dashed border-trace-strong px-6 py-10 text-center">
          <p className="text-sm text-ink-muted">
            No saved bins yet. Create one here, or open an anonymous bin and claim it.
          </p>
        </div>
      ) : (
        <ul className="divide-y divide-trace rounded-lg border border-trace">
          {bins.map((bin) => {
            const expired = now !== null && new Date(bin.expiresAt).getTime() <= now;
            return (
              <li key={bin.id} className="flex items-center gap-4 px-4 py-3">
                <Link
                  href={`/bins/${bin.id}`}
                  className="flex min-w-0 flex-1 flex-col gap-0.5 rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor"
                >
                  <span className="truncate text-sm font-medium text-ink">{bin.name ?? "Untitled bin"}</span>
                  <span className="truncate font-mono text-xs text-ink-faint">/h/{bin.token}</span>
                </Link>
                <span className="shrink-0 font-mono text-xs text-ink-muted tabular-nums">
                  {bin.requestCount} req
                </span>
                <span className={`hidden shrink-0 text-xs sm:inline ${expired ? "text-amber" : "text-ink-faint"}`}>
                  {expired ? "expired" : `until ${new Date(bin.expiresAt).toLocaleDateString("en-GB")}`}
                </span>
                <button
                  type="button"
                  onClick={() => void remove(bin)}
                  aria-label={`Delete ${bin.name ?? bin.token}`}
                  className="shrink-0 rounded px-2 py-1 text-xs text-ink-faint transition-colors duration-150 hover:text-fault focus-visible:outline-2 focus-visible:outline-phosphor"
                >
                  Delete
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
