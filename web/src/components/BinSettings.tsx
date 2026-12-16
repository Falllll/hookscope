"use client";

import { useEffect, useState, type FormEvent } from "react";
import { ApiError, getBin, updateBin, type Bin, type BinUpdate, type SignatureSchemeName } from "@/lib/api";
import { headerLines, parseHeaderLines } from "@/lib/headers";

const FIELD =
  "rounded-md border border-trace-strong bg-bench-inset px-3 text-sm text-ink placeholder:text-ink-faint focus-visible:border-phosphor focus-visible:outline-none";

const LABEL = "text-[11px] font-medium uppercase tracking-[0.08em] text-ink-faint";

const SCHEMES: { value: SignatureSchemeName | ""; label: string; hint: string }[] = [
  { value: "", label: "Off", hint: "No signature check." },
  { value: "github", label: "GitHub", hint: "X-Hub-Signature-256: sha256=HMAC(body)" },
  { value: "stripe", label: "Stripe", hint: "Stripe-Signature: t=…,v1=HMAC(t.body), 5 min tolerance" },
  { value: "hmac_sha256", label: "HMAC-SHA256", hint: "X-Signature (or X-Webhook-Signature…): hex or base64 HMAC(body)" },
];

/**
 * The bin's custom response (what the capture URL answers) and signature check settings.
 * The signing secret is write-only: the API only says whether one is set.
 */
export function BinSettings({
  binId,
  viewerSecret,
  onClose,
  onSaved,
}: {
  binId: string;
  viewerSecret: string | undefined;
  onClose: () => void;
  onSaved: (bin: Bin) => void;
}) {
  const [bin, setBin] = useState<Bin | null>(null);
  const [scheme, setScheme] = useState<SignatureSchemeName | "">("");
  const [state, setState] = useState<"idle" | "saving" | "saved">("idle");
  const [errors, setErrors] = useState<string[]>([]);

  useEffect(() => {
    let cancelled = false;
    getBin(binId, viewerSecret)
      .then((loaded) => {
        if (cancelled) return;
        setBin(loaded);
        setScheme(loaded.signature?.scheme ?? "");
      })
      .catch(() => {
        if (!cancelled) setErrors(["Could not load the bin settings."]);
      });
    return () => {
      cancelled = true;
    };
  }, [binId, viewerSecret]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const parsed = parseHeaderLines(String(data.get("headers") ?? ""));
    if ("error" in parsed) {
      setErrors([parsed.error]);
      return;
    }
    const changes: BinUpdate = {
      responseStatus: Number(data.get("status")),
      responseHeaders: parsed.headers,
      responseBody: String(data.get("body") ?? ""),
      signatureScheme: scheme === "" ? null : scheme,
    };
    const secret = String(data.get("secret") ?? "");
    if (secret !== "") changes.signatureSecret = secret;
    if (scheme === "") changes.signatureSecret = null;

    setState("saving");
    setErrors([]);
    try {
      const saved = await updateBin(binId, viewerSecret, changes);
      setBin(saved);
      setState("saved");
      onSaved(saved);
      (event.target as HTMLFormElement).querySelector<HTMLInputElement>("input[name=secret]")!.value = "";
      window.setTimeout(() => setState("idle"), 1500);
    } catch (caught) {
      setState("idle");
      setErrors(
        caught instanceof ApiError && caught.status === 422
          ? Object.values(caught.errors).flat()
          : ["Could not save the settings."],
      );
    }
  }

  return (
    <aside
      role="dialog"
      aria-modal="false"
      aria-label="Bin settings"
      className="fixed inset-y-0 right-0 z-20 flex w-full max-w-md flex-col border-l border-trace-strong bg-bench-raised"
    >
      <div className="flex h-12 shrink-0 items-center justify-between border-b border-trace px-5">
        <h2 className="text-sm font-semibold">Bin settings</h2>
        <button
          type="button"
          onClick={onClose}
          className="rounded px-2 py-1 text-xs text-ink-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-phosphor"
        >
          Close
        </button>
      </div>
      {!bin ? (
        <p className={`p-5 text-sm ${errors.length > 0 ? "text-fault" : "text-ink-faint"}`}>
          {errors[0] ?? "Loading…"}
        </p>
      ) : (
        <form onSubmit={save} className="flex min-h-0 flex-1 flex-col">
          <div className="flex min-h-0 flex-1 flex-col gap-7 overflow-y-auto p-5">
            <fieldset className="flex flex-col gap-3">
              <legend className={LABEL}>Response to the sender</legend>
              <p className="text-xs text-ink-faint">What the capture URL answers. Always served sandboxed (no scripts).</p>
              <label className="flex items-center gap-3">
                <span className="w-16 text-xs text-ink-muted">Status</span>
                <input
                  name="status"
                  type="number"
                  min={100}
                  max={599}
                  required
                  defaultValue={bin.response?.status ?? 200}
                  className={`${FIELD} h-9 w-24 font-mono tabular-nums`}
                />
              </label>
              <label className="flex flex-col gap-1.5">
                <span className="text-xs text-ink-muted">Headers, one per line</span>
                <textarea
                  name="headers"
                  rows={3}
                  spellCheck={false}
                  defaultValue={headerLines(bin.response?.headers ?? {})}
                  placeholder="Content-Type: application/json"
                  className={`${FIELD} py-2 font-mono text-[13px]`}
                />
              </label>
              <label className="flex flex-col gap-1.5">
                <span className="text-xs text-ink-muted">Body</span>
                <textarea
                  name="body"
                  rows={5}
                  spellCheck={false}
                  defaultValue={bin.response?.body ?? ""}
                  className={`${FIELD} py-2 font-mono text-[13px]`}
                />
              </label>
            </fieldset>

            <fieldset className="flex flex-col gap-3">
              <legend className={LABEL}>Signature check</legend>
              <div role="radiogroup" aria-label="Signature scheme" className="grid grid-cols-4 rounded-md border border-trace-strong p-0.5 text-xs">
                {SCHEMES.map((option) => (
                  <button
                    key={option.value}
                    type="button"
                    role="radio"
                    aria-checked={scheme === option.value}
                    onClick={() => setScheme(option.value)}
                    className={`h-8 rounded font-medium transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-phosphor ${
                      scheme === option.value ? "bg-bench text-ink" : "text-ink-faint hover:text-ink-muted"
                    }`}
                  >
                    {option.label}
                  </button>
                ))}
              </div>
              <p className="font-mono text-[11px] text-ink-faint">{SCHEMES.find((option) => option.value === scheme)?.hint}</p>
              {scheme !== "" && (
                <label className="flex flex-col gap-1.5">
                  <span className="text-xs text-ink-muted">
                    Signing secret{" "}
                    {bin.signature?.secretSet && <span className="text-phosphor">· saved (leave empty to keep)</span>}
                  </span>
                  <input
                    name="secret"
                    type="password"
                    autoComplete="off"
                    placeholder={bin.signature?.secretSet ? "••••••••" : "whsec_… or your webhook secret"}
                    className={`${FIELD} h-9 font-mono text-[13px]`}
                  />
                  <span className="text-[11px] text-ink-faint">Stored encrypted. Never shown again.</span>
                </label>
              )}
            </fieldset>

            {errors.length > 0 && (
              <ul role="alert" className="flex flex-col gap-1 text-xs text-fault">
                {errors.map((error) => (
                  <li key={error}>{error}</li>
                ))}
              </ul>
            )}
          </div>
          <div className="flex shrink-0 items-center justify-end gap-3 border-t border-trace px-5 py-3">
            {state === "saved" && <span className="text-xs text-phosphor">Saved</span>}
            <button
              type="submit"
              disabled={state === "saving"}
              className="h-9 rounded-md bg-phosphor px-4 text-sm font-semibold text-bench transition-[opacity,transform] duration-150 hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-wait disabled:opacity-60"
            >
              {state === "saving" ? "Saving…" : "Save settings"}
            </button>
          </div>
        </form>
      )}
    </aside>
  );
}
