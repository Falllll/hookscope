"use client";

import { useMemo, useSyncExternalStore } from "react";
import { loadBins, type SavedBin } from "./binStore";

function subscribe(onChange: () => void): () => void {
  window.addEventListener("storage", onChange);
  return () => window.removeEventListener("storage", onChange);
}

/** Raw string snapshot keeps useSyncExternalStore stable between renders. */
function snapshot(): string {
  return window.localStorage.getItem("hookscope.bins") ?? "[]";
}

function serverSnapshot(): null {
  return null;
}

/** Saved bins, or null while rendering on the server / before hydration. */
export function useSavedBins(): SavedBin[] | null {
  const raw = useSyncExternalStore(subscribe, snapshot, serverSnapshot);
  return useMemo(() => {
    if (raw === null) return null;
    const storage = { getItem: () => raw } as unknown as Storage;
    return loadBins(storage);
  }, [raw]);
}
