"use client";

import { useSyncExternalStore } from "react";
import { fetchUser, type User } from "./api";

/** undefined = not known yet (loading or server render), null = signed out. */
type Snapshot = User | null | undefined;

let current: Snapshot;
let loading: Promise<void> | null = null;
const listeners = new Set<() => void>();

function emit() {
  for (const listener of listeners) listener();
}

export function setUser(user: User | null): void {
  current = user;
  emit();
}

export function refreshUser(): Promise<void> {
  loading ??= fetchUser()
    .then((user) => setUser(user))
    .catch(() => setUser(null))
    .finally(() => {
      loading = null;
    });
  return loading;
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  if (current === undefined) void refreshUser();
  return () => listeners.delete(listener);
}

export function useUser(): Snapshot {
  return useSyncExternalStore(
    subscribe,
    () => current,
    () => undefined,
  );
}
