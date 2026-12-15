"use client";

import Link from "next/link";
import { useNow } from "@/lib/useNow";
import { useSavedBins } from "@/lib/useSavedBins";

export function SavedBins() {
  const bins = useSavedBins();
  const now = useNow();

  if (bins === null || bins.length === 0) return null;

  return (
    <section aria-labelledby="saved-bins" className="flex flex-col gap-3">
      <h2 id="saved-bins" className="text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint">
        Bins in this browser
      </h2>
      <ul className="divide-y divide-trace rounded-lg border border-trace">
        {bins.map((bin) => {
          const expired = now !== null && new Date(bin.expiresAt).getTime() <= now;
          return (
            <li key={bin.id}>
              <Link
                href={`/bins/${bin.id}`}
                className="flex items-center justify-between gap-4 px-4 py-3 font-mono text-sm transition-colors duration-150 hover:bg-bench-raised focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-phosphor"
              >
                <span className="truncate text-ink">/h/{bin.token}</span>
                <span className={`shrink-0 text-xs ${expired ? "text-amber" : "text-ink-faint"}`}>
                  {expired ? "expired" : `expires ${new Date(bin.expiresAt).toLocaleString("en-GB")}`}
                </span>
              </Link>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
