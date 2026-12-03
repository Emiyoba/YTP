"use client";

import { useState } from "react";

import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";

/** Save or unsave an opportunity (M3.4). Saved opportunities are private to the young person. */
export function SaveButton({ postingId, title, initialSaved }: { postingId: string; title: string; initialSaved: boolean }) {
  const [saved, setSaved] = useState(initialSaved);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function toggle() {
    setBusy(true);
    setError(null);
    try {
      if (saved) await api.delete(`/me/saved-opportunities/${postingId}`);
      else await api.put(`/me/saved-opportunities/${postingId}`);
      setSaved(!saved);
    } catch (e) {
      setError(describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-1">
      <Button type="button" variant={saved ? "outline" : "default"} className="min-h-11" disabled={busy} aria-pressed={saved} onClick={() => void toggle()}>
        {saved ? "Saved" : "Save"}
        <span className="sr-only"> {title}</span>
      </Button>
      <p role="status" aria-live="polite" className="text-sm">
        {error ?? (saved ? "Saved to your list. Only you can see it." : "")}
      </p>
    </div>
  );
}
