"use client";

import { usePathname, useRouter } from "next/navigation";
import { useState } from "react";

import { api } from "@/lib/api-client";
import { workspacePaths } from "@/lib/auth/routing";
import type { SessionUser, WorkspaceSlug } from "@/lib/auth/types";

/**
 * Lists only the workspaces the API says this user may open. Switching is
 * remembered server-side (PUT /me/workspace), which also re-checks access.
 */
export function WorkspaceSwitcher({ workspaces }: { workspaces: SessionUser["workspaces"] }) {
  const router = useRouter();
  const pathname = usePathname() ?? "";
  const [pending, setPending] = useState(false);

  const current = workspaces.find((w) => pathname.startsWith(workspacePaths[w.slug]))?.slug ?? "";

  if (workspaces.length === 0) return null;
  if (workspaces.length === 1) {
    return <span className="text-sm text-white/80">{workspaces[0].name}</span>;
  }

  async function onChange(slug: WorkspaceSlug) {
    setPending(true);
    try {
      await api.put("/me/workspace", { workspace: slug });
    } finally {
      router.push(workspacePaths[slug]);
      setPending(false);
    }
  }

  return (
    <label className="flex items-center gap-2 text-sm text-white/80">
      <span className="hidden sm:inline">Workspace</span>
      <select
        aria-label="Switch workspace"
        value={current}
        disabled={pending}
        onChange={(e) => onChange(e.target.value as WorkspaceSlug)}
        className="h-9 rounded-md border border-white/20 bg-brand-navy-700 px-2 text-white"
      >
        {current === "" && <option value="">Choose…</option>}
        {workspaces.map((w) => (
          <option key={w.slug} value={w.slug}>
            {w.name}
          </option>
        ))}
      </select>
    </label>
  );
}
