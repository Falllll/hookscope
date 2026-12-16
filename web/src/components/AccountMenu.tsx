"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { logout } from "@/lib/api";
import { setUser, useUser } from "@/lib/useUser";

const LINK =
  "rounded px-1 text-xs text-ink-muted transition-colors duration-150 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor";

export function AccountMenu() {
  const user = useUser();
  const router = useRouter();

  if (user === undefined) return <span className="h-4 w-24" aria-hidden />;

  if (user === null) {
    return (
      <nav aria-label="Account" className="flex items-center gap-4">
        <Link href="/login" className={LINK}>
          Sign in
        </Link>
        <Link href="/register" className={LINK}>
          Create account
        </Link>
      </nav>
    );
  }

  async function signOut() {
    try {
      await logout();
    } finally {
      setUser(null);
      router.push("/");
    }
  }

  return (
    <nav aria-label="Account" className="flex items-center gap-4">
      <Link href="/bins" className={LINK}>
        My bins
      </Link>
      <span className="max-w-40 truncate text-xs text-ink-faint" title={user.email}>
        {user.email}
      </span>
      <button type="button" onClick={signOut} className={LINK}>
        Sign out
      </button>
    </nav>
  );
}
