import { execFileSync } from "node:child_process";
import { expect, test } from "./fixtures";
import { ECHO_URL } from "./stack";

/** Send a webhook the way a user would: with curl from a terminal. */
function curl(url: string, body: string, headers: Record<string, string>) {
  const args = ["-s", "-o", "-", "-w", "\n%{http_code}", "-X", "POST", url, "--data-binary", body];
  for (const [name, value] of Object.entries(headers)) args.push("-H", `${name}: ${value}`);
  const out = execFileSync("curl", args, { encoding: "utf8" });
  return Number(out.trim().split("\n").pop());
}

test("create bin -> curl a request -> appears live -> replay", async ({ page, scan }) => {
  const polls: string[] = [];
  page.on("request", (request) => {
    if (/\/requests\?after=/.test(request.url())) polls.push(request.url());
  });

  // 1. Create an anonymous bin.
  await page.goto("/");
  await scan(page, "home");
  await page.getByRole("button", { name: "New capture bin" }).click();
  await page.waitForURL(/\/bins\/[0-9a-f-]{36}$/);
  const captureUrl = await page.locator("code[title^='http']").getAttribute("title");
  expect(captureUrl).toMatch(/\/h\/[A-Za-z0-9]{22}$/);

  // 2. The viewer subscribes over Reverb (no polling while live).
  await expect(page.locator("[data-link='live']")).toBeVisible({ timeout: 20_000 });
  polls.length = 0;

  // 3. curl a request; it appears without a page reload.
  const payload = JSON.stringify({ event: "order.paid", id: "e2e-1" });
  expect(curl(`${captureUrl}/webhooks/orders?src=e2e`, payload, { "Content-Type": "application/json", "X-E2E": "yes" })).toBe(200);

  const list = page.getByRole("list", { name: "Captured requests" });
  await expect(list.getByText("/webhooks/orders")).toBeVisible({ timeout: 10_000 });
  expect(polls, "request should arrive over the socket, not by polling").toEqual([]);
  await expect(page.locator("[data-link='live']")).toBeVisible();

  // 4. Open it: the raw body and headers are shown.
  await list.getByText("/webhooks/orders").click();
  await expect(page.getByText('"order.paid"').first()).toBeVisible();
  await scan(page, "bin viewer with a request open");

  // 5. Replay to the local echo server; the result arrives via ReplayFinished.
  await page.getByLabel("Target URL").fill(`${ECHO_URL}/e2e`);
  await page.getByRole("button", { name: "Replay", exact: true }).click();
  const sent = page.locator("[data-replay='sent']").first();
  await expect(sent).toBeVisible({ timeout: 20_000 });
  await expect(sent).toContainText("200");
  // The echo server saw the same body and header.
  await expect(sent.locator("pre")).toContainText('"x-e2e": "yes"', { ignoreCase: true });
  await expect(sent.locator("pre")).toContainText("order.paid");
  await scan(page, "replay result");

  // 6. The cloud metadata address stays blocked even with the dev allowlist on.
  await page.getByLabel("Target URL").fill("http://169.254.169.254/latest/meta-data/");
  await page.getByRole("button", { name: "Replay", exact: true }).click();
  const blocked = page.locator("[data-replay='blocked']").first();
  await expect(blocked).toBeVisible({ timeout: 20_000 });
  await expect(blocked).toContainText("cloud metadata");
});
