import Echo from "laravel-echo";
import Pusher from "pusher-js";
import { apiUrl, csrfHeaders, type RequestSummary } from "./api";
import type { SocketStatus } from "./liveLink";

export type SocketConfig = {
  key: string;
  host: string;
  port: number;
  scheme: "http" | "https";
};

/**
 * Reverb settings from NEXT_PUBLIC_REVERB_*. Without a key the viewer stays on polling.
 * The variables are referenced literally so Next inlines them into the client bundle.
 */
export function socketConfig(
  env: Record<string, string | undefined> = {
    NEXT_PUBLIC_REVERB_APP_KEY: process.env.NEXT_PUBLIC_REVERB_APP_KEY,
    NEXT_PUBLIC_REVERB_HOST: process.env.NEXT_PUBLIC_REVERB_HOST,
    NEXT_PUBLIC_REVERB_PORT: process.env.NEXT_PUBLIC_REVERB_PORT,
    NEXT_PUBLIC_REVERB_SCHEME: process.env.NEXT_PUBLIC_REVERB_SCHEME,
  },
): SocketConfig | null {
  const key = env.NEXT_PUBLIC_REVERB_APP_KEY?.trim();
  if (!key) return null;
  const scheme = env.NEXT_PUBLIC_REVERB_SCHEME === "https" ? "https" : "http";
  const port = Number.parseInt(env.NEXT_PUBLIC_REVERB_PORT ?? "", 10);
  return {
    key,
    host: env.NEXT_PUBLIC_REVERB_HOST?.trim() || "localhost",
    port: Number.isFinite(port) ? port : scheme === "https" ? 443 : 8080,
    scheme,
  };
}

export function isRequestSummary(value: unknown): value is RequestSummary {
  if (typeof value !== "object" || value === null) return false;
  const row = value as Record<string, unknown>;
  return (
    typeof row.id === "string" &&
    typeof row.sequence === "number" &&
    typeof row.method === "string" &&
    typeof row.path === "string" &&
    typeof row.bodySize === "number" &&
    typeof row.receivedAt === "string"
  );
}

type Options = {
  config: SocketConfig;
  binId: string;
  /** Anonymous bins: sent as a header to the broadcasting auth endpoint, never in a URL. */
  viewerSecret?: string;
  onRequest: (row: RequestSummary) => void;
  /** ReplayFinished: the id of the captured request whose replay finished. */
  onReplayFinished?: (capturedRequestId: string) => void;
  onStatus: (status: SocketStatus) => void;
};

/** Subscribe to private-bin.{id}. Returns a cleanup that leaves and disconnects. */
/** The captured request id from a ReplayFinished payload, or null when the payload is not one. */
export function replayFinishedRequestId(payload: unknown): string | null {
  const replay = typeof payload === "object" && payload !== null ? (payload as { replay?: unknown }).replay : null;
  const id = typeof replay === "object" && replay !== null ? (replay as { capturedRequestId?: unknown }).capturedRequestId : null;
  return typeof id === "string" ? id : null;
}

export function connectBinSocket({ config, binId, viewerSecret, onRequest, onReplayFinished, onStatus }: Options): () => void {
  const echo = new Echo({
    broadcaster: "reverb",
    Pusher,
    key: config.key,
    wsHost: config.host,
    wsPort: config.port,
    wssPort: config.port,
    forceTLS: config.scheme === "https",
    enabledTransports: ["ws", "wss"],
    // Our own handler: the API's auth endpoint takes the viewer secret as a header and the
    // owner's Sanctum session cookie (credentials: include), which pusher-js's XHR would not send.
    channelAuthorization: {
      customHandler: (
        params: { socketId: string; channelName: string },
        callback: (error: Error | null, data: { auth: string } | null) => void,
      ) => {
        csrfHeaders()
          .then((csrf) =>
            fetch(apiUrl("/api/broadcasting/auth"), {
              method: "POST",
              credentials: "include",
              headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                ...csrf,
                ...(viewerSecret ? { "X-Viewer-Secret": viewerSecret } : {}),
              },
              body: JSON.stringify({ socket_id: params.socketId, channel_name: params.channelName }),
            }),
          )
          .then(async (response) => {
            if (!response.ok) throw new Error(`Channel auth failed with ${response.status}`);
            callback(null, (await response.json()) as { auth: string });
          })
          .catch((error: unknown) => callback(error instanceof Error ? error : new Error("Channel auth failed"), null));
      },
    },
    withoutInterceptors: true,
  });

  let subscribed = false;
  onStatus("connecting");

  const stopWatching = echo.connector.onConnectionChange((status) => {
    if (status === "connected") {
      if (subscribed) onStatus("subscribed");
      return;
    }
    subscribed = status === "connecting" || status === "reconnecting" ? subscribed : false;
    onStatus(status === "connecting" || status === "reconnecting" ? "connecting" : "down");
  });

  echo
    .private(`bin.${binId}`)
    .subscribed(() => {
      subscribed = true;
      onStatus("subscribed");
    })
    .error(() => {
      subscribed = false;
      onStatus("down");
    })
    .listen(".RequestCaptured", (payload: unknown) => {
      const row = typeof payload === "object" && payload !== null ? (payload as { request?: unknown }).request : null;
      if (isRequestSummary(row)) onRequest(row);
    })
    .listen(".ReplayFinished", (payload: unknown) => {
      const id = replayFinishedRequestId(payload);
      if (id !== null) onReplayFinished?.(id);
    });

  return () => {
    stopWatching();
    echo.leave(`bin.${binId}`);
    echo.disconnect();
  };
}
