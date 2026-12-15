export function sequenceLabel(sequence: number): string {
  return `#${String(sequence).padStart(4, "0")}`;
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function formatClock(iso: string, timeZone?: string): string {
  const date = new Date(iso);
  const time = date.toLocaleTimeString("en-GB", { hour12: false, timeZone });
  return `${time}.${String(date.getMilliseconds()).padStart(3, "0")}`;
}

export type BodyView = { kind: "json" | "form" | "text" | "binary" | "empty"; text: string };

/**
 * Decide how to show a captured body. Always returns plain text: the caller
 * renders it inside <pre>, never as HTML.
 */
export function describeBody(
  body: { encoding: "utf8" | "base64"; content: string },
  contentType: string | null,
): BodyView {
  if (body.content === "") return { kind: "empty", text: "" };
  if (body.encoding === "base64") return { kind: "binary", text: body.content };

  const type = (contentType ?? "").toLowerCase();

  if (type.includes("json") || /^\s*[[{]/.test(body.content)) {
    try {
      return { kind: "json", text: JSON.stringify(JSON.parse(body.content), null, 2) };
    } catch {
      // Not valid JSON after all: fall through to text.
    }
  }

  if (type.includes("application/x-www-form-urlencoded")) {
    const params = new URLSearchParams(body.content);
    const lines = [...params.entries()].map(([key, value]) => `${key} = ${value}`);
    return { kind: "form", text: lines.join("\n") };
  }

  return { kind: "text", text: body.content };
}

export function curlExample(captureUrl: string): string {
  return `curl -X POST '${captureUrl}/demo' -H 'Content-Type: application/json' -d '{"hello":"hookscope"}'`;
}
