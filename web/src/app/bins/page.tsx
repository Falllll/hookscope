import { MyBins } from "@/components/MyBins";
import { SiteHeader } from "@/components/SiteHeader";

export default function MyBinsPage() {
  return (
    <div className="flex min-h-dvh flex-col">
      <SiteHeader />
      <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col px-6 py-16">
        <MyBins />
      </main>
    </div>
  );
}
