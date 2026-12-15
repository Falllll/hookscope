"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { ApiError, createAnonymousBin } from "@/lib/api";
import { saveBin } from "@/lib/binStore";

export function CreateBinButton() {
  const router = useRouter();
  const [state, setState] = useState<"idle" | "creating">("idle");
  const [error, setError] = useState<string | null>(null);

  async function create() {
    setState("creating");
    setError(null);
    try {
      const { bin, viewerSecret } = await createAnonymousBin();
      saveBin({
        id: bin.id,
        token: bin.token,
        captureUrl: bin.captureUrl,
        viewerSecret,
        expiresAt: bin.expiresAt,
        createdAt: bin.createdAt,
      });
      router.push(`/bins/${bin.id}`);
    } catch (caught) {
      setState("idle");
      if (caught instanceof ApiError && caught.status === 429) {
        setError("You have reached today's limit for anonymous bins from this network.");
      } else {
        setError("Could not reach the HookScope API. Is it running?");
      }
    }
  }

  return (
    <div className="flex flex-col items-start gap-3">
      <button
        type="button"
        onClick={create}
        disabled={state === "creating"}
        className="h-11 rounded-md bg-phosphor px-5 text-sm font-semibold text-bench transition-[opacity,transform] duration-150 hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-phosphor active:scale-[0.97] disabled:cursor-wait disabled:opacity-60"
      >
        {state === "creating" ? "Creating bin…" : "New capture bin"}
      </button>
      {error && (
        <p role="alert" className="text-sm text-fault">
          {error}
        </p>
      )}
    </div>
  );
}
