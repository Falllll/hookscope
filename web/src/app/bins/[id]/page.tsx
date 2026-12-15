import { Suspense } from "react";
import { BinViewer } from "@/components/BinViewer";
import { SiteHeader } from "@/components/SiteHeader";

async function Viewer({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return <BinViewer binId={id} />;
}

export default function BinPage({ params }: PageProps<"/bins/[id]">) {
  return (
    <div className="flex h-dvh flex-col">
      <SiteHeader />
      <Suspense fallback={<p className="p-6 text-sm text-ink-faint">Opening bin…</p>}>
        <Viewer params={params} />
      </Suspense>
    </div>
  );
}
