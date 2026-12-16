"use client";

import { useState } from "react";
import { ApiError, claimBin } from "@/lib/api";
import { forgetBin } from "@/lib/binStore";

/**
 * Turns this browser's anonymous bin into a saved bin on the signed-in account.
 * After the claim the viewer secret is dead, so it is dropped from localStorage.
 */
export function ClaimButton({ binId, viewerSecret }: { binId: string; viewerSecret: string }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function claim() {
    setBusy(true);
    setError(null);
    try {
      await claimBin(binId, viewerSecret);
      // The viewer re-renders from localStorage and reopens the bin with the session.
      forgetBin(binId);
      window.dispatchEvent(new StorageEvent("storage"));
    } catch (caught) {
      setBusy(false);
      setError(
        caught instanceof ApiError && caught.status === 422
          ? (Object.values(caught.errors)[0]?.[0] ?? "Could not save this bin.")
          : "Could not save this bin.",
      );
    }
  }

  return (
    <span className="flex items-center gap-2">
      <button
        type="button"
        onClick={claim}
        disabled={busy}
        className="h-7 rounded border border-trace-strong px-2.5 text-xs font-medium text-ink transition-[border-color,transform] duration-150 hover:border-phosphor focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-wait disabled:opacity-60"
      >
        {busy ? "Saving…" : "Save to my bins"}
      </button>
      {error && (
        <span role="alert" className="text-xs text-fault">
          {error}
        </span>
      )}
    </span>
  );
}
