/**
 * Anonymous bins are opened with a viewer secret that only this browser holds.
 * They are kept in localStorage; nothing here is sent anywhere except as the
 * X-Viewer-Secret header to our own API.
 */
export type SavedBin = {
  id: string;
  token: string;
  captureUrl: string;
  viewerSecret: string;
  expiresAt: string;
  createdAt: string;
};

const KEY = "hookscope.bins";

function isSavedBin(value: unknown): value is SavedBin {
  if (typeof value !== "object" || value === null) return false;
  const v = value as Record<string, unknown>;
  return ["id", "token", "captureUrl", "viewerSecret", "expiresAt", "createdAt"].every(
    (field) => typeof v[field] === "string",
  );
}

export function loadBins(storage: Storage | undefined = globalThis.localStorage): SavedBin[] {
  if (!storage) return [];
  try {
    const parsed: unknown = JSON.parse(storage.getItem(KEY) ?? "[]");
    return Array.isArray(parsed) ? parsed.filter(isSavedBin) : [];
  } catch {
    return [];
  }
}

export function saveBin(bin: SavedBin, storage: Storage | undefined = globalThis.localStorage): void {
  if (!storage) return;
  const others = loadBins(storage).filter((existing) => existing.id !== bin.id);
  storage.setItem(KEY, JSON.stringify([bin, ...others]));
}

export function findBin(id: string, storage: Storage | undefined = globalThis.localStorage): SavedBin | undefined {
  return loadBins(storage).find((bin) => bin.id === id);
}

export function forgetBin(id: string, storage: Storage | undefined = globalThis.localStorage): void {
  if (!storage) return;
  storage.setItem(KEY, JSON.stringify(loadBins(storage).filter((bin) => bin.id !== id)));
}
