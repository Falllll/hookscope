import Link from "next/link";
import { ApiStatus } from "./ApiStatus";

export function SiteHeader() {
  return (
    <header className="flex h-12 shrink-0 items-center justify-between border-b border-trace px-6">
      <Link
        href="/"
        className="font-mono text-sm font-semibold tracking-tight text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-phosphor"
      >
        hookscope<span className="text-phosphor">_</span>
      </Link>
      <ApiStatus />
    </header>
  );
}
