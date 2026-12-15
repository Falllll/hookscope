import type { RequestSummary } from "./api";

/** Merge freshly polled rows into the list: newest first, no duplicates. */
export function mergeRequests(current: RequestSummary[], incoming: RequestSummary[]): RequestSummary[] {
  if (incoming.length === 0) return current;
  const byId = new Map(current.map((row) => [row.id, row]));
  for (const row of incoming) byId.set(row.id, row);
  return [...byId.values()].sort((a, b) => b.sequence - a.sequence);
}

export function latestSequence(rows: RequestSummary[]): number {
  return rows.reduce((max, row) => Math.max(max, row.sequence), 0);
}
