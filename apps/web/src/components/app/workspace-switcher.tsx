"use client";

import { ChevronDownIcon, LayoutGridIcon } from "lucide-react";
import { usePathname } from "next/navigation";
import { useState } from "react";

import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { api } from "@/lib/api-client";
import { workspacePaths } from "@/lib/auth/routing";
import type { SessionUser, WorkspaceSlug } from "@/lib/auth/types";
import { goTo } from "@/lib/navigation";

/**
 * Lists only the workspaces the API says this user may open, as a menu (U2). Switching is
 * remembered server-side (PUT /me/workspace), which also re-checks access.
 */
export function WorkspaceSwitcher({ workspaces }: { workspaces: SessionUser["workspaces"] }) {
  const pathname = usePathname() ?? "";
  const [pending, setPending] = useState(false);

  const current = workspaces.find((w) => pathname.startsWith(workspacePaths[w.slug]));

  if (workspaces.length === 0) return null;
  if (workspaces.length === 1) {
    return <span className="hidden text-sm text-white/80 sm:inline">{workspaces[0].name}</span>;
  }

  async function onChange(slug: WorkspaceSlug) {
    if (slug === current?.slug) return;
    setPending(true);
    try {
      await api.put("/me/workspace", { workspace: slug });
    } finally {
      goTo(workspacePaths[slug]); // a full load, so the header and pages show the new workspace
      setPending(false);
    }
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        aria-label={current ? `Switch workspace, now ${current.name}` : "Switch workspace"}
        disabled={pending}
        className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-white/20 bg-white/5 px-3 text-sm text-white transition-colors hover:bg-white/10 disabled:opacity-60 data-popup-open:bg-white/10"
      >
        <LayoutGridIcon aria-hidden="true" className="size-4 text-brand-gold" />
        <span className="max-sm:sr-only">{current?.name ?? "Workspace"}</span>
        <ChevronDownIcon aria-hidden="true" className="size-4 text-white/70" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuGroup>
          <DropdownMenuLabel>Workspaces</DropdownMenuLabel>
          <DropdownMenuRadioGroup value={current?.slug ?? ""} onValueChange={(slug: WorkspaceSlug) => onChange(slug)}>
            {workspaces.map((w) => (
              <DropdownMenuRadioItem key={w.slug} value={w.slug}>
                {w.name}
              </DropdownMenuRadioItem>
            ))}
          </DropdownMenuRadioGroup>
        </DropdownMenuGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
