"use client";

import { useEffect, useState } from "react";
import { checkSignature, getCurl, type SignatureCheck } from "@/lib/api";

const BADGE: Record<SignatureCheck["status"], { label: string; tone: string }> = {
  valid: { label: "Signature valid", tone: "border-phosphor/40 text-phosphor" },
  invalid: { label: "Signature invalid", tone: "border-fault/50 text-fault" },
  too_old: { label: "Signature too old", tone: "border-amber/50 text-amber" },
  missing_header: { label: "No signature header", tone: "border-amber/40 text-amber" },
  malformed: { label: "Malformed signature", tone: "border-amber/40 text-amber" },
  not_configured: { label: "Signature check off", tone: "border-trace-strong text-ink-faint" },
};

const SCHEME_LABEL = { hmac_sha256: "HMAC-SHA256", github: "GitHub", stripe: "Stripe" } as const;

export function SignatureBadge({ check }: { check: SignatureCheck }) {
  const badge = BADGE[check.status];
  return (
    <span
      data-signature={check.status}
      title={check.message}
      className={`inline-flex h-7 items-center gap-1.5 rounded border px-2 font-mono text-[11px] ${badge.tone}`}
    >
      {badge.label}
      {check.scheme && <span className="text-ink-faint">· {SCHEME_LABEL[check.scheme]}</span>}
    </span>
  );
}

/**
 * Per-request tools: signature verdict (re-checked when the bin's settings change)
 * and "Copy as cURL" (a shell-escaped command built by the API).
 */
export function RequestTools({
  binId,
  requestId,
  viewerSecret,
  settingsVersion,
  onConfigure,
}: {
  binId: string;
  requestId: string;
  viewerSecret: string | undefined;
  settingsVersion: number;
  onConfigure: () => void;
}) {
  const [check, setCheck] = useState<SignatureCheck | null>(null);
  const [copy, setCopy] = useState<"idle" | "copied" | "failed">("idle");

  useEffect(() => {
    let cancelled = false;
    checkSignature(binId, requestId, viewerSecret)
      .then((result) => {
        if (!cancelled) setCheck(result);
      })
      .catch(() => {
        if (!cancelled) setCheck(null);
      });
    return () => {
      cancelled = true;
    };
  }, [binId, requestId, viewerSecret, settingsVersion]);

  async function copyCurl() {
    try {
      await navigator.clipboard.writeText(await getCurl(binId, requestId, viewerSecret));
      setCopy("copied");
    } catch {
      setCopy("failed");
    }
    window.setTimeout(() => setCopy("idle"), 1500);
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      {check && (
        <div className="flex flex-col gap-1">
          <div className="flex items-center gap-2">
            <SignatureBadge check={check} />
            {check.status === "not_configured" && (
              <button type="button" onClick={onConfigure} className="text-xs text-phosphor underline-offset-4 hover:underline">
                Set up
              </button>
            )}
          </div>
          {check.status !== "valid" && check.status !== "not_configured" && (
            <p className="max-w-md text-xs text-ink-faint">{check.message}</p>
          )}
        </div>
      )}
      <button
        type="button"
        onClick={copyCurl}
        className="ml-auto h-8 shrink-0 rounded-md border border-trace-strong px-3 text-xs font-medium text-ink-muted transition-[color,background-color,transform] duration-150 hover:bg-bench-raised hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97]"
      >
        {copy === "copied" ? "Copied" : copy === "failed" ? "Copy failed" : "Copy as cURL"}
      </button>
    </div>
  );
}
