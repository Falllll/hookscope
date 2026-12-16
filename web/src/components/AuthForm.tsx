"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { ApiError, login, register } from "@/lib/api";
import { setUser } from "@/lib/useUser";

type Mode = "login" | "register";

const FIELD =
  "h-10 rounded-md border border-trace-strong bg-bench-inset px-3 text-sm text-ink placeholder:text-ink-faint focus-visible:border-phosphor focus-visible:outline-none";

export function AuthForm({ mode }: { mode: Mode }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const value = (key: string) => String(data.get(key) ?? "");
    setBusy(true);
    setErrors({});
    try {
      const user =
        mode === "login"
          ? await login({ email: value("email"), password: value("password") })
          : await register({
              name: value("name"),
              email: value("email"),
              password: value("password"),
              password_confirmation: value("password_confirmation"),
            });
      setUser(user);
      router.push("/bins");
    } catch (caught) {
      setBusy(false);
      if (caught instanceof ApiError && caught.status === 422) {
        setErrors(Object.fromEntries(Object.entries(caught.errors).map(([key, list]) => [key, list[0] ?? ""])));
      } else if (caught instanceof ApiError && caught.status === 429) {
        setErrors({ form: "Too many attempts. Wait a minute and try again." });
      } else {
        setErrors({ form: "Could not reach the HookScope API. Is it running?" });
      }
    }
  }

  const field = (name: string, label: string, type: string, autoComplete: string) => (
    <label className="flex flex-col gap-1.5">
      <span className="text-xs font-medium text-ink-muted">{label}</span>
      <input
        name={name}
        type={type}
        required
        autoComplete={autoComplete}
        aria-invalid={errors[name] ? true : undefined}
        aria-describedby={errors[name] ? `${name}-error` : undefined}
        className={FIELD}
      />
      {errors[name] && (
        <span id={`${name}-error`} className="text-xs text-fault">
          {errors[name]}
        </span>
      )}
    </label>
  );

  return (
    <form onSubmit={submit} noValidate className="flex w-full max-w-sm flex-col gap-4">
      <h1 className="text-[22px] font-semibold tracking-tight">{mode === "login" ? "Sign in" : "Create an account"}</h1>
      <p className="text-sm text-ink-muted text-pretty">
        {mode === "login"
          ? "Saved bins stay alive for 7 days after their last request."
          : "Keep up to 20 bins. Each one lives 7 days after its last request."}
      </p>
      {mode === "register" && field("name", "Name", "text", "name")}
      {field("email", "Email", "email", "email")}
      {field("password", "Password", "password", mode === "login" ? "current-password" : "new-password")}
      {mode === "register" && field("password_confirmation", "Confirm password", "password", "new-password")}
      {errors.form && (
        <p role="alert" className="text-sm text-fault">
          {errors.form}
        </p>
      )}
      <button
        type="submit"
        disabled={busy}
        className="mt-2 h-10 rounded-md bg-phosphor text-sm font-semibold text-bench transition-[opacity,transform] duration-150 hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-wait disabled:opacity-60"
      >
        {busy ? "Working…" : mode === "login" ? "Sign in" : "Create account"}
      </button>
      <p className="text-xs text-ink-faint">
        {mode === "login" ? (
          <>
            No account?{" "}
            <Link href="/register" className="text-phosphor underline-offset-4 hover:underline">
              Create one
            </Link>
          </>
        ) : (
          <>
            Have an account?{" "}
            <Link href="/login" className="text-phosphor underline-offset-4 hover:underline">
              Sign in
            </Link>
          </>
        )}
      </p>
    </form>
  );
}
