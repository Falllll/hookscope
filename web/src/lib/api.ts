export type Health = {
  ok: boolean;
  database: boolean;
};

export type Bin = {
  id: string;
  token: string;
  captureUrl: string;
  name: string | null;
  anonymous: boolean;
  requestCount: number;
  lastRequestAt: string | null;
  expiresAt: string;
  createdAt: string;
  response?: BinResponse;
  signature?: { scheme: SignatureSchemeName | null; secretSet: boolean };
};

export type BinResponse = {
  status: number;
  headers: Record<string, string>;
  body: string;
};

export type SignatureSchemeName = "hmac_sha256" | "github" | "stripe";

export type BinUpdate = {
  name?: string | null;
  responseStatus?: number;
  responseHeaders?: Record<string, string>;
  responseBody?: string;
  signatureScheme?: SignatureSchemeName | null;
  signatureSecret?: string | null;
};

export type SignatureCheck = {
  scheme: SignatureSchemeName | null;
  status: "valid" | "invalid" | "too_old" | "missing_header" | "malformed" | "not_configured";
  valid: boolean;
  message: string;
  header: string | null;
  timestamp: number | null;
};

export type Replay = {
  id: string;
  capturedRequestId: string;
  targetUrl: string;
  status: "queued" | "sent" | "failed" | "blocked";
  resolvedIp: string | null;
  response: {
    status: number;
    headers: Record<string, string[]>;
    body: { encoding: "utf8" | "base64"; content: string };
    truncated: boolean;
  } | null;
  durationMs: number | null;
  error: string | null;
  createdAt: string;
};

export type RequestSummary = {
  id: string;
  sequence: number;
  method: string;
  path: string;
  contentType: string | null;
  bodySize: number;
  ip: string | null;
  receivedAt: string;
};

export type RequestDetail = RequestSummary & {
  query: Record<string, unknown>;
  headers: Record<string, (string | null)[]>;
  body: { encoding: "utf8" | "base64"; content: string };
};

export type User = {
  id: string;
  name: string;
  email: string;
};

export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
    readonly errors: Record<string, string[]> = {},
  ) {
    super(message);
    this.name = "ApiError";
  }
}

const DEFAULT_API_URL = "http://localhost:8000";

export function apiUrl(path: string, base: string | undefined = process.env.NEXT_PUBLIC_API_URL): string {
  const root = (base && base.trim() !== "" ? base : DEFAULT_API_URL).replace(/\/+$/, "");
  return `${root}/${path.replace(/^\/+/, "")}`;
}

export function isHealth(value: unknown): value is Health {
  if (typeof value !== "object" || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return typeof record.ok === "boolean" && typeof record.database === "boolean";
}

type Fetcher = typeof fetch;

const XSRF_COOKIE = "XSRF-TOKEN";

/** Laravel's XSRF-TOKEN cookie (readable by JS on purpose), sent back as X-XSRF-TOKEN. */
export function xsrfToken(cookie: string = typeof document === "undefined" ? "" : document.cookie): string | null {
  for (const part of cookie.split(";")) {
    const [name, ...rest] = part.trim().split("=");
    if (name === XSRF_COOKIE) return decodeURIComponent(rest.join("="));
  }
  return null;
}

/**
 * Sanctum SPA auth: requests from the web app carry the session cookie, and
 * every state-changing request carries the CSRF token from /sanctum/csrf-cookie.
 */
export async function csrfHeaders(fetcher: Fetcher = fetch, refresh = false): Promise<Record<string, string>> {
  let token = refresh ? null : xsrfToken();
  if (token === null) {
    await fetcher(apiUrl("/sanctum/csrf-cookie"), { credentials: "include", cache: "no-store" });
    token = xsrfToken();
  }
  return token === null ? {} : { "X-XSRF-TOKEN": token };
}

async function request<T>(
  path: string,
  init: RequestInit & { viewerSecret?: string } = {},
  fetcher: Fetcher = fetch,
): Promise<T> {
  const { viewerSecret, headers, ...rest } = init;
  const method = (rest.method ?? "GET").toUpperCase();
  const safe = method === "GET" || method === "HEAD";
  const send = async (refreshCsrf: boolean) =>
    fetcher(apiUrl(path), {
      ...rest,
      cache: "no-store",
      credentials: "include",
      headers: {
        Accept: "application/json",
        ...(rest.body !== undefined ? { "Content-Type": "application/json" } : {}),
        ...(safe ? {} : await csrfHeaders(fetcher, refreshCsrf)),
        ...(viewerSecret ? { "X-Viewer-Secret": viewerSecret } : {}),
        ...headers,
      },
    });

  let response = await send(false);
  // 419 = CSRF token does not match the session (expired session, or cookies replaced
  // by a concurrent response). Fetch a fresh token once and retry.
  if (response.status === 419 && !safe) response = await send(true);

  if (!response.ok) {
    let message = `Request failed with status ${response.status}`;
    let errors: Record<string, string[]> = {};
    try {
      const body: unknown = await response.json();
      if (typeof body === "object" && body !== null) {
        if ("message" in body && typeof body.message === "string") message = body.message;
        if ("errors" in body && typeof body.errors === "object" && body.errors !== null) {
          errors = body.errors as Record<string, string[]>;
        }
      }
    } catch {
      // Non-JSON error body: keep the generic message.
    }
    throw new ApiError(response.status, message, errors);
  }

  if (response.status === 204) return undefined as T;
  return (await response.json()) as T;
}

export async function fetchHealth(fetcher: Fetcher = fetch): Promise<Health> {
  const body = await request<unknown>("/api/health", {}, fetcher);
  if (!isHealth(body)) {
    throw new Error("Unexpected health response");
  }
  return body;
}

export async function createAnonymousBin(fetcher: Fetcher = fetch): Promise<{ bin: Bin; viewerSecret: string }> {
  const body = await request<{ data: Bin; meta: { viewerSecret: string } }>(
    "/api/bins/anonymous",
    { method: "POST" },
    fetcher,
  );
  return { bin: body.data, viewerSecret: body.meta.viewerSecret };
}

export async function getBin(id: string, viewerSecret: string | undefined, fetcher: Fetcher = fetch): Promise<Bin> {
  const body = await request<{ data: Bin }>(`/api/bins/${encodeURIComponent(id)}`, { viewerSecret }, fetcher);
  return body.data;
}

export async function listRequests(
  binId: string,
  viewerSecret: string | undefined,
  after = 0,
  fetcher: Fetcher = fetch,
): Promise<RequestSummary[]> {
  const query = after > 0 ? `?after=${after}` : "";
  const body = await request<{ data: RequestSummary[] }>(
    `/api/bins/${encodeURIComponent(binId)}/requests${query}`,
    { viewerSecret },
    fetcher,
  );
  return body.data;
}

export async function getRequest(
  binId: string,
  requestId: string,
  viewerSecret: string | undefined,
  fetcher: Fetcher = fetch,
): Promise<RequestDetail> {
  const body = await request<{ data: RequestDetail }>(
    `/api/bins/${encodeURIComponent(binId)}/requests/${encodeURIComponent(requestId)}`,
    { viewerSecret },
    fetcher,
  );
  return body.data;
}

/* ---- Accounts (Sanctum session) ---- */

/** The signed-in user, or null when there is no session. */
export async function fetchUser(fetcher: Fetcher = fetch): Promise<User | null> {
  try {
    const body = await request<{ data: User }>("/api/user", {}, fetcher);
    return body.data;
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 401) return null;
    throw caught;
  }
}

export async function register(
  input: { name: string; email: string; password: string; password_confirmation: string },
  fetcher: Fetcher = fetch,
): Promise<User> {
  const body = await request<{ data: User }>("/api/register", { method: "POST", body: JSON.stringify(input) }, fetcher);
  return body.data;
}

export async function login(input: { email: string; password: string }, fetcher: Fetcher = fetch): Promise<User> {
  const body = await request<{ data: User }>("/api/login", { method: "POST", body: JSON.stringify(input) }, fetcher);
  return body.data;
}

export async function logout(fetcher: Fetcher = fetch): Promise<void> {
  await request<void>("/api/logout", { method: "POST" }, fetcher);
}

export async function listMyBins(fetcher: Fetcher = fetch): Promise<Bin[]> {
  const body = await request<{ data: Bin[] }>("/api/bins", {}, fetcher);
  return body.data;
}

export async function createSavedBin(name: string | null, fetcher: Fetcher = fetch): Promise<Bin> {
  const body = await request<{ data: Bin }>("/api/bins", { method: "POST", body: JSON.stringify({ name }) }, fetcher);
  return body.data;
}

export async function deleteBin(id: string, fetcher: Fetcher = fetch): Promise<void> {
  await request<void>(`/api/bins/${encodeURIComponent(id)}`, { method: "DELETE" }, fetcher);
}

export async function claimBin(id: string, viewerSecret: string, fetcher: Fetcher = fetch): Promise<Bin> {
  const body = await request<{ data: Bin }>(
    `/api/bins/${encodeURIComponent(id)}/claim`,
    { method: "POST", viewerSecret },
    fetcher,
  );
  return body.data;
}

/* ---- Inspect tools (owner or viewer secret) ---- */

export async function updateBin(
  id: string,
  viewerSecret: string | undefined,
  changes: BinUpdate,
  fetcher: Fetcher = fetch,
): Promise<Bin> {
  const body = await request<{ data: Bin }>(
    `/api/bins/${encodeURIComponent(id)}`,
    { method: "PATCH", body: JSON.stringify(changes), viewerSecret },
    fetcher,
  );
  return body.data;
}

export async function getCurl(
  binId: string,
  requestId: string,
  viewerSecret: string | undefined,
  fetcher: Fetcher = fetch,
): Promise<string> {
  const body = await request<{ data: { curl: string } }>(
    `/api/bins/${encodeURIComponent(binId)}/requests/${encodeURIComponent(requestId)}/curl`,
    { viewerSecret },
    fetcher,
  );
  return body.data.curl;
}

export async function checkSignature(
  binId: string,
  requestId: string,
  viewerSecret: string | undefined,
  fetcher: Fetcher = fetch,
): Promise<SignatureCheck> {
  const body = await request<{ data: SignatureCheck }>(
    `/api/bins/${encodeURIComponent(binId)}/requests/${encodeURIComponent(requestId)}/signature`,
    { viewerSecret },
    fetcher,
  );
  return body.data;
}

export async function clearRequests(binId: string, viewerSecret: string | undefined, fetcher: Fetcher = fetch): Promise<void> {
  await request<void>(`/api/bins/${encodeURIComponent(binId)}/requests`, { method: "DELETE", viewerSecret }, fetcher);
}

/* ---- Replay ---- */

function replaysPath(binId: string, requestId: string): string {
  return `/api/bins/${encodeURIComponent(binId)}/requests/${encodeURIComponent(requestId)}/replays`;
}

export async function replayRequest(
  binId: string,
  requestId: string,
  viewerSecret: string | undefined,
  targetUrl: string,
  fetcher: Fetcher = fetch,
): Promise<Replay> {
  const body = await request<{ data: Replay }>(
    replaysPath(binId, requestId),
    { method: "POST", body: JSON.stringify({ targetUrl }), viewerSecret },
    fetcher,
  );
  return body.data;
}

export async function listReplays(
  binId: string,
  requestId: string,
  viewerSecret: string | undefined,
  fetcher: Fetcher = fetch,
): Promise<Replay[]> {
  const body = await request<{ data: Replay[] }>(replaysPath(binId, requestId), { viewerSecret }, fetcher);
  return body.data;
}
