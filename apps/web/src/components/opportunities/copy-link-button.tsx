"use client";

import { useState } from "react";

import { Button } from "@/components/ui/button";

/** Copies the opportunity's public link, for sharing on WhatsApp or by email (D-109). */
export function CopyLinkButton({ path, title }: { path: string; title: string }) {
  const [state, setState] = useState<"idle" | "copied" | "failed">("idle");

  async function copy() {
    const url = `${window.location.origin}${path}`;
    try {
      await navigator.clipboard.writeText(url);
      setState("copied");
    } catch {
      setState("failed");
    }
  }

  return (
    <div className="space-y-1">
      <Button type="button" variant="outline" className="min-h-11 w-full" onClick={() => void copy()}>
        Copy link<span className="sr-only"> to {title}</span>
      </Button>
      <p role="status" aria-live="polite" className="text-xs text-muted-foreground">
        {state === "copied" ? "Link copied. Paste it into WhatsApp, SMS or email." : state === "failed" ? "Could not copy. Copy the address from your browser instead." : ""}
      </p>
    </div>
  );
}
