import type { ComponentProps, ReactNode } from "react";

import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { cn } from "@/lib/utils";

/** Labelled input with an accessible error message. */
export function Field({
  id,
  label,
  error,
  hint,
  className,
  inputClassName = "h-10",
  ...input
}: { id: string; label: string; error?: string; hint?: ReactNode; inputClassName?: string } & ComponentProps<typeof Input>) {
  const describedBy = [error ? `${id}-error` : null, hint ? `${id}-hint` : null].filter(Boolean).join(" ");
  return (
    <div className={cn("space-y-1.5", className)}>
      <Label htmlFor={id}>{label}</Label>
      <Input
        id={id}
        name={id}
        className={inputClassName}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy || undefined}
        {...input}
      />
      {hint && (
        <p id={`${id}-hint`} className="text-xs text-muted-foreground">
          {hint}
        </p>
      )}
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

/** Form-level message. `tone="error"` is announced immediately to screen readers. */
export function FormMessage({ tone, children }: { tone: "error" | "success" | "info"; children: ReactNode }) {
  return (
    <p
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "rounded-lg border px-3 py-2 text-sm",
        // Darker red text for WCAG AA contrast on the tinted background (found by axe in Stage 4.2).
        tone === "error" && "border-destructive/30 bg-destructive/5 text-red-800",
        tone === "success" && "border-emerald-600/30 bg-emerald-50 text-emerald-800",
        tone === "info" && "border-primary/20 bg-secondary text-secondary-foreground",
      )}
    >
      {children}
    </p>
  );
}
