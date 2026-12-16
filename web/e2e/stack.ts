import path from "node:path";

/**
 * The e2e stack runs on its own ports with its own SQLite database, so it never
 * touches the dev servers (8000 / 8080 / 3000) or the dev database.
 */
export const API_DIR = path.resolve(__dirname, "../../api");
export const E2E_DB = path.join(API_DIR, "database", "e2e.sqlite");

export const PORTS = { api: 8100, reverb: 8180, web: 3100, echo: 9100 } as const;

export const API_URL = `http://localhost:${PORTS.api}`;
export const WEB_URL = `http://localhost:${PORTS.web}`;
export const ECHO_URL = `http://127.0.0.1:${PORTS.echo}`;

/** Real environment variables win over api/.env (phpdotenv is immutable), so these override it. */
export const apiEnv: Record<string, string> = {
  APP_ENV: "local",
  APP_URL: API_URL,
  FRONTEND_URL: WEB_URL,
  SANCTUM_STATEFUL_DOMAINS: `localhost:${PORTS.web}`,
  DB_CONNECTION: "sqlite",
  DB_DATABASE: E2E_DB,
  QUEUE_CONNECTION: "database",
  BROADCAST_CONNECTION: "reverb",
  REVERB_APP_ID: "hookscope-e2e",
  REVERB_APP_KEY: "hookscope-e2e-key",
  REVERB_APP_SECRET: "hookscope-e2e-secret",
  REVERB_HOST: "localhost",
  REVERB_PORT: String(PORTS.reverb),
  REVERB_SERVER_PORT: String(PORTS.reverb),
  REVERB_SCHEME: "http",
  REVERB_ALLOWED_ORIGINS: "localhost",
  // Every run creates bins from 127.0.0.1; the real 5/day limit is covered by Pest.
  HOOKSCOPE_ANONYMOUS_BINS_PER_IP_PER_DAY: "1000",
  // Development allowlist so replay can reach the local echo server (169.254.0.0/16 stays blocked).
  HOOKSCOPE_REPLAY_DEV_ALLOW_CIDRS: "127.0.0.1/32",
};

export const webEnv: Record<string, string> = {
  NEXT_PUBLIC_API_URL: API_URL,
  NEXT_PUBLIC_REVERB_APP_KEY: apiEnv.REVERB_APP_KEY!,
  NEXT_PUBLIC_REVERB_HOST: "localhost",
  NEXT_PUBLIC_REVERB_PORT: String(PORTS.reverb),
  NEXT_PUBLIC_REVERB_SCHEME: "http",
  // Separate build dir: next dev locks its dist dir, and the dev server on :3000 uses .next.
  HOOKSCOPE_NEXT_DIST_DIR: ".next-e2e",
};

export function withEnv(extra: Record<string, string>): Record<string, string> {
  const base: Record<string, string> = {};
  for (const [key, value] of Object.entries(process.env)) if (value !== undefined) base[key] = value;
  return { ...base, ...extra };
}
