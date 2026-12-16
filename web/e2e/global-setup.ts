import { execFileSync, spawn, type ChildProcess } from "node:child_process";
import { rmSync, writeFileSync } from "node:fs";
import { API_DIR, E2E_DB, apiEnv } from "./stack";

function stop(child: ChildProcess) {
  if (child.pid === undefined || child.exitCode !== null) return;
  if (process.platform === "win32") {
    execFileSync("taskkill", ["/PID", String(child.pid), "/T", "/F"], { stdio: "ignore" });
  } else {
    child.kill("SIGTERM");
  }
}

/** Fresh e2e database, then the queue worker (it has no port, so it is not a webServer). */
export default async function globalSetup() {
  rmSync(E2E_DB, { force: true });
  writeFileSync(E2E_DB, "");
  execFileSync("php", ["artisan", "migrate", "--force", "--no-interaction"], {
    cwd: API_DIR,
    env: { ...process.env, ...apiEnv },
    stdio: "inherit",
  });

  const worker = spawn("php", ["artisan", "queue:work", "--sleep=1", "--tries=1"], {
    cwd: API_DIR,
    env: { ...process.env, ...apiEnv },
    stdio: "ignore",
  });

  return async () => {
    stop(worker);
  };
}
