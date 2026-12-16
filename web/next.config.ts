import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // The Playwright e2e stack runs its own dev server next to the normal one (see e2e/stack.ts).
  distDir: process.env.HOOKSCOPE_NEXT_DIST_DIR || ".next",
  // No generated AGENTS.md or upgrade notes: the repo keeps no .md files.
  agentRules: false,
  experimental: {
    agentUpgrade: false,
  },
  cacheComponents: true,
  partialPrefetching: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
