"use client";

import type { RequestSummary } from "@/lib/api";
import { formatBytes, formatClock, sequenceLabel } from "@/lib/format";

type Props = {
  rows: RequestSummary[];
  selectedId: string | null;
  freshIds: ReadonlySet<string>;
  onSelect: (id: string) => void;
};

export function RequestList({ rows, selectedId, freshIds, onSelect }: Props) {
  return (
    <ol aria-label="Captured requests" className="flex flex-col">
      {rows.map((row) => {
        const selected = row.id === selectedId;
        return (
          <li key={row.id} className={freshIds.has(row.id) ? "row-arrive" : undefined}>
            <button
              type="button"
              onClick={() => onSelect(row.id)}
              aria-current={selected ? "true" : undefined}
              className={`grid w-full grid-cols-[3.5rem_4.5rem_1fr] items-baseline gap-x-2 gap-y-0.5 border-l-2 px-4 py-2.5 text-left font-mono transition-colors duration-150 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-phosphor ${
                selected ? "border-ink bg-bench-raised" : "border-transparent hover:bg-bench-raised/60"
              }`}
            >
              <span className="text-xs tabular-nums text-ink-faint">{sequenceLabel(row.sequence)}</span>
              <span className="text-xs font-semibold text-ink">{row.method}</span>
              <span className="truncate text-sm text-ink" title={row.path}>
                {row.path}
              </span>
              <span className="col-start-2 col-end-4 flex min-w-0 gap-3 text-[11px] whitespace-nowrap tabular-nums text-ink-faint">
                <span>{formatClock(row.receivedAt)}</span>
                <span>{formatBytes(row.bodySize)}</span>
                {row.contentType && <span className="truncate">{row.contentType}</span>}
              </span>
            </button>
          </li>
        );
      })}
    </ol>
  );
}
