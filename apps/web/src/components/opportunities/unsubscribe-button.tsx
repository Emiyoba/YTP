"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";

/** One button that turns job alert and recommendation emails off (M3.9.1, D-128 J3; M3.10). */
export function UnsubscribeButton({ token }: { token: string }) {
  const [state, setState] = useState<"idle" | "busy" | "done">("idle");
  const [error, setError] = useState<string | null>(null);

  async function stop() {
    setState("busy");
    setError(null);
    try {
      await api.post("/job-alerts/unsubscribe", { token });
      setState("done");
    } catch (e) {
      setError(describeError(e));
      setState("idle");
    }
  }

  return (
    <div className="space-y-3">
      {state !== "done" && (
        <Button type="button" className="min-h-11" disabled={state === "busy"} onClick={() => void stop()}>
          Stop job alert emails
        </Button>
      )}
      <div role="status" aria-live="polite">
        {state === "done" && <FormMessage tone="success">Job alert and recommendation emails are off.</FormMessage>}
        {error && <FormMessage tone="error">{error}</FormMessage>}
      </div>
    </div>
  );
}
