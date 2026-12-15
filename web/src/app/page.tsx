import { CreateBinButton } from "@/components/CreateBinButton";
import { SavedBins } from "@/components/SavedBins";
import { SiteHeader } from "@/components/SiteHeader";

export default function Home() {
  return (
    <div className="flex min-h-dvh flex-col">
      <SiteHeader />
      <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-12 px-6 py-20">
        <div className="flex flex-col gap-4">
          <h1 className="text-[28px] font-semibold tracking-tight text-balance">Capture a webhook and read every byte.</h1>
          <p className="max-w-prose text-ink-muted text-pretty">
            A new bin gives you a URL that records any request sent to it: method, path, query, headers and the raw
            body. Anonymous bins last 24 hours and open only in this browser.
          </p>
          <div className="pt-2">
            <CreateBinButton />
          </div>
        </div>
        <SavedBins />
      </main>
    </div>
  );
}
