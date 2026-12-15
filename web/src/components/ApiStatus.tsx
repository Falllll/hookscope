"use client";

import { useEffect, useState } from "react";
import { fetchHealth } from "@/lib/api";

type Status = "checking" | "online" | "degraded" | "offline";

const LABELS: Record<Status, string> = {
  checking: "Checking API…",
  online: "API online",
  degraded: "API up, database unreachable",
  offline: "API offline",
};

const DOT: Record<Status, string> = {
  checking: "bg-ink-faint",
  online: "bg-phosphor",
  degraded: "bg-amber",
  offline: "bg-fault",
};

export function ApiStatus() {
  const [status, setStatus] = useState<Status>("checking");

  useEffect(() => {
    let cancelled = false;
    fetchHealth()
      .then((health) => {
        if (!cancelled) setStatus(health.ok ? "online" : "degraded");
      })
      .catch(() => {
        if (!cancelled) setStatus("offline");
      });
    return () => {
      cancelled = true;
    };
  }, []);

  return (
    <span role="status" className="inline-flex items-center gap-2 text-xs text-ink-faint">
      <span aria-hidden className={`h-1.5 w-1.5 rounded-full ${DOT[status]}`} />
      {LABELS[status]}
    </span>
  );
}
