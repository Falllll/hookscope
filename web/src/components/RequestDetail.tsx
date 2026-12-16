"use client";

import { useMemo, useState } from "react";
import type { RequestDetail as Detail } from "@/lib/api";
import { describeBody, formatBytes, formatClock, sequenceLabel } from "@/lib/format";
import { CopyButton } from "./CopyButton";

function SectionLabel({ children }: { children: React.ReactNode }) {
  return <h3 className="text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint">{children}</h3>;
}

function KeyValueTable({ rows, label }: { rows: [string, string][]; label: string }) {
  return (
    <table aria-label={label} className="w-full table-fixed border-collapse font-mono text-[13px]">
      <tbody>
        {rows.map(([key, value], index) => (
          <tr key={`${key}-${index}`} className="border-b border-trace last:border-b-0 align-top">
            <th scope="row" className="w-[min(34%,16rem)] py-1.5 pr-4 text-left font-normal break-all text-ink-muted">
              {key}
            </th>
            <td className="py-1.5 break-all whitespace-pre-wrap text-ink">{value}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function flattenQuery(query: Record<string, unknown>): [string, string][] {
  return Object.entries(query).map(([key, value]) => [
    key,
    typeof value === "string" ? value : JSON.stringify(value),
  ]);
}

function downloadBase64(content: string, filename: string) {
  const bytes = Uint8Array.from(atob(content), (char) => char.charCodeAt(0));
  const url = URL.createObjectURL(new Blob([bytes], { type: "application/octet-stream" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}

/**
 * Everything shown here is attacker-controlled. It is only ever rendered as
 * React text children (escaped), never through dangerouslySetInnerHTML.
 */
export function RequestDetail({
  detail,
  tools,
  replay,
}: {
  detail: Detail;
  tools?: React.ReactNode;
  replay?: React.ReactNode;
}) {
  const view = useMemo(() => describeBody(detail.body, detail.contentType), [detail]);
  const [mode, setMode] = useState<"pretty" | "raw">("pretty");
  const canPretty = view.kind === "json" || view.kind === "form";
  const shown = canPretty && mode === "pretty" ? view.text : detail.body.content;

  const headerRows: [string, string][] = Object.entries(detail.headers).flatMap(([name, values]) =>
    values.map((value): [string, string] => [name, value ?? ""]),
  );
  const queryRows = flattenQuery(detail.query);

  return (
    <article className="flex flex-col gap-8 p-6">
      <header className="flex flex-col gap-2">
        <h2 className="flex items-baseline gap-3 font-mono text-lg font-semibold tracking-tight text-ink">
          <span>{detail.method}</span>
          <span className="break-all font-normal">{detail.path}</span>
        </h2>
        <p className="flex flex-wrap gap-x-4 gap-y-1 font-mono text-xs tabular-nums text-ink-faint">
          <span>{sequenceLabel(detail.sequence)}</span>
          <span>{formatClock(detail.receivedAt)}</span>
          {detail.ip && <span>from {detail.ip}</span>}
          <span>{formatBytes(detail.bodySize)}</span>
          {detail.contentType && <span>{detail.contentType}</span>}
        </p>
        {tools && <div className="pt-2">{tools}</div>}
      </header>

      {replay}

      <section className="flex flex-col gap-3" aria-label="Body">
        <div className="flex items-center justify-between gap-4">
          <SectionLabel>Body</SectionLabel>
          <div className="flex items-center gap-2">
            {canPretty && (
              <div className="flex rounded-md border border-trace-strong p-0.5 text-xs">
                {(["pretty", "raw"] as const).map((option) => (
                  <button
                    key={option}
                    type="button"
                    aria-pressed={mode === option}
                    onClick={() => setMode(option)}
                    className={`h-7 rounded px-2.5 font-medium capitalize transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-phosphor ${
                      mode === option ? "bg-bench-raised text-ink" : "text-ink-faint hover:text-ink-muted"
                    }`}
                  >
                    {option}
                  </button>
                ))}
              </div>
            )}
            {view.kind === "binary" && (
              <button
                type="button"
                onClick={() => downloadBase64(detail.body.content, `request-${detail.sequence}.bin`)}
                className="h-8 rounded-md border border-trace-strong px-3 text-xs font-medium text-ink-muted hover:bg-bench-raised hover:text-ink focus-visible:outline-2 focus-visible:outline-phosphor"
              >
                Download
              </button>
            )}
            {view.kind !== "empty" && <CopyButton value={detail.body.content} />}
          </div>
        </div>
        {view.kind === "empty" ? (
          <p className="text-sm text-ink-faint">No body.</p>
        ) : (
          <>
            {view.kind === "binary" && (
              <p className="text-xs text-amber">Binary body. Shown as base64; download to get the original bytes.</p>
            )}
            <pre
              data-testid="body"
              className="max-h-[28rem] overflow-auto rounded-md border border-trace bg-bench-inset p-4 font-mono text-[13px] leading-relaxed whitespace-pre-wrap break-all text-ink"
            >
              {shown}
            </pre>
          </>
        )}
      </section>

      {queryRows.length > 0 && (
        <section className="flex flex-col gap-3" aria-label="Query">
          <SectionLabel>Query</SectionLabel>
          <KeyValueTable rows={queryRows} label="Query parameters" />
        </section>
      )}

      <section className="flex flex-col gap-3" aria-label="Headers">
        <SectionLabel>Headers · {headerRows.length}</SectionLabel>
        <KeyValueTable rows={headerRows} label="Request headers" />
      </section>
    </article>
  );
}
