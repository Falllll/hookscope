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

export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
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

async function request<T>(
  path: string,
  init: RequestInit & { viewerSecret?: string } = {},
  fetcher: Fetcher = fetch,
): Promise<T> {
  const { viewerSecret, headers, ...rest } = init;
  const response = await fetcher(apiUrl(path), {
    ...rest,
    cache: "no-store",
    headers: {
      Accept: "application/json",
      ...(viewerSecret ? { "X-Viewer-Secret": viewerSecret } : {}),
      ...headers,
    },
  });

  if (!response.ok) {
    let message = `Request failed with status ${response.status}`;
    try {
      const body: unknown = await response.json();
      if (typeof body === "object" && body !== null && "message" in body && typeof body.message === "string") {
        message = body.message;
      }
    } catch {
      // Non-JSON error body: keep the generic message.
    }
    throw new ApiError(response.status, message);
  }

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

export async function getBin(id: string, viewerSecret: string, fetcher: Fetcher = fetch): Promise<Bin> {
  const body = await request<{ data: Bin }>(`/api/bins/${encodeURIComponent(id)}`, { viewerSecret }, fetcher);
  return body.data;
}

export async function listRequests(
  binId: string,
  viewerSecret: string,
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
  viewerSecret: string,
  fetcher: Fetcher = fetch,
): Promise<RequestDetail> {
  const body = await request<{ data: RequestDetail }>(
    `/api/bins/${encodeURIComponent(binId)}/requests/${encodeURIComponent(requestId)}`,
    { viewerSecret },
    fetcher,
  );
  return body.data;
}
