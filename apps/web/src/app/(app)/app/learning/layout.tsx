import { Suspense } from "react";

import { AreaFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { learningAreaNav } from "@/lib/workspace-nav";

/** The Learning Centre every signed-in account has (M8.5 B1, X1, X29), like the mentorship area. */
export default function LearningLayout({ children }: LayoutProps<"/app/learning">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <AreaFrame label="Learning" items={() => learningAreaNav}>
        {children}
      </AreaFrame>
    </Suspense>
  );
}
