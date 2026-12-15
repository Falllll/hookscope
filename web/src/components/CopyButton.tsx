"use client";

import { useState } from "react";

export function CopyButton({ value, label = "Copy" }: { value: string; label?: string }) {
  const [copied, setCopied] = useState(false);

  async function copy() {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1500);
    } catch {
      setCopied(false);
    }
  }

  return (
    <button
      type="button"
      onClick={copy}
      className="h-8 shrink-0 rounded-md border border-trace-strong px-3 text-xs font-medium text-ink-muted transition-[color,background-color,transform] duration-150 hover:bg-bench-raised hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97]"
    >
      {copied ? "Copied" : label}
    </button>
  );
}
