import AxeBuilder from "@axe-core/playwright";
import { test as base, expect, type Page } from "@playwright/test";

/**
 * Every spec fails on a browser console error, any 5xx, or a 419 (CSRF) from the app.
 * `scan(page)` runs an axe accessibility check (WCAG 2.x A/AA) on the current screen.
 */
export const test = base.extend<{ scan: (page: Page, screen: string) => Promise<void> }>({
  page: async ({ page }, provide) => {
    const problems: string[] = [];
    page.on("console", (message) => {
      // Chrome logs every 4xx/5xx as "Failed to load resource"; statuses are judged below instead
      // (a guest's 401 from /api/user is expected).
      if (message.type() === "error" && !message.text().startsWith("Failed to load resource")) {
        problems.push(`console error: ${message.text()}`);
      }
    });
    page.on("pageerror", (error) => problems.push(`page error: ${error.message}`));
    page.on("response", (response) => {
      // 5xx = server bug; 419 = CSRF/session mix-up (must never reach the user, even if retried).
      if (response.status() >= 500 || response.status() === 419) {
        problems.push(`${response.status()} from ${response.request().method()} ${response.url()}`);
      }
    });

    await provide(page);

    expect(problems, "console errors / 5xx responses").toEqual([]);
  },
  scan: async ({}, provide) => {
    await provide(async (page, screen) => {
      const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
      const violations = results.violations.map(
        (violation) =>
          `${screen}: ${violation.id} (${violation.impact}) - ${violation.help} :: ${violation.nodes
            .map((node) => `${node.target.join(" ")} ${node.failureSummary ?? ""}`)
            .join(" | ")}`,
      );
      expect(violations, `axe on ${screen}`).toEqual([]);
    });
  },
});

export { expect };
