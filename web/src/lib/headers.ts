/** Mirrors the API's rules for custom response headers (api: Bins/Support/ResponseHeaders). */
export const FORBIDDEN_HEADERS = new Set([
  "connection",
  "content-length",
  "content-security-policy",
  "content-security-policy-report-only",
  "keep-alive",
  "proxy-authenticate",
  "proxy-connection",
  "set-cookie",
  "set-cookie2",
  "te",
  "trailer",
  "transfer-encoding",
  "upgrade",
  "x-content-type-options",
]);

const TOKEN = /^[!#$%&'*+.^_`|~0-9A-Za-z-]{1,64}$/;

/** Parse "Name: value" lines into a header map. Returns the first problem as an error. */
export function parseHeaderLines(text: string): { headers: Record<string, string> } | { error: string } {
  const headers: Record<string, string> = {};
  for (const [index, raw] of text.split("\n").entries()) {
    const line = raw.trim();
    if (line === "") continue;
    const colon = line.indexOf(":");
    if (colon <= 0) return { error: `Line ${index + 1}: use "Name: value".` };
    const name = line.slice(0, colon).trim();
    const value = line.slice(colon + 1).trim();
    if (!TOKEN.test(name)) return { error: `Line ${index + 1}: "${name}" is not a valid header name.` };
    if (FORBIDDEN_HEADERS.has(name.toLowerCase())) return { error: `"${name}" cannot be set on a capture response.` };
    if (value.length > 1024) return { error: `Line ${index + 1}: value is longer than 1024 characters.` };
    headers[name] = value;
  }
  if (Object.keys(headers).length > 20) return { error: "At most 20 headers." };
  return { headers };
}

export function headerLines(headers: Record<string, string>): string {
  return Object.entries(headers)
    .map(([name, value]) => `${name}: ${value}`)
    .join("\n");
}
