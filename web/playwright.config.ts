import path from "node:path";
import { defineConfig, devices } from "@playwright/test";
import { API_DIR, PORTS, WEB_URL, apiEnv, webEnv, withEnv } from "./e2e/stack";

/*
 * End-to-end: create bin -> curl a request -> appears live -> replay.
 * Local only for now (see DECISIONS.md): `npm run e2e` starts its own stack on
 * ports 8100 (api), 8180 (Reverb), 3100 (web) and 9100 (echo server).
 */
export default defineConfig({
  testDir: "./e2e",
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 60_000,
  reporter: [["list"]],
  globalSetup: "./e2e/global-setup.ts",
  use: {
    baseURL: WEB_URL,
    trace: "retain-on-failure",
  },
  projects: [
    {
      name: "chromium",
      use: { ...devices["Desktop Chrome"] },
      // Project servers start after globalSetup (fresh database first).
      webServer: [
        {
          name: "api",
          // Laravel's own router script (what `artisan serve` runs); it expects public/ as cwd.
          // Not `artisan serve`: it drops non-passthrough env vars, which would lose the overrides above.
          command: `php -S 127.0.0.1:${PORTS.api} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
          cwd: path.join(API_DIR, "public"),
          env: withEnv(apiEnv),
          url: `http://127.0.0.1:${PORTS.api}/up`,
          stderr: "ignore", // php -S writes an access log line per request
          reuseExistingServer: false,
          timeout: 60_000,
        },
        {
          name: "reverb",
          command: `php artisan reverb:start --port=${PORTS.reverb}`,
          cwd: API_DIR,
          env: withEnv(apiEnv),
          port: PORTS.reverb,
          reuseExistingServer: false,
        },
        {
          name: "echo",
          command: `php -S 127.0.0.1:${PORTS.echo} tests/Fixtures/echo-server.php`,
          cwd: API_DIR,
          port: PORTS.echo,
          stderr: "ignore",
          reuseExistingServer: false,
        },
        {
          name: "web",
          command: `npx next dev --port ${PORTS.web}`,
          env: withEnv(webEnv),
          url: WEB_URL,
          reuseExistingServer: false,
          timeout: 120_000,
        },
      ],
    },
  ],
});
