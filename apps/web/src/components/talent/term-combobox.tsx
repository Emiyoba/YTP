"use client";

import { useEffect, useId, useRef, useState, type KeyboardEvent } from "react";

import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { cn } from "@/lib/utils";

export type TermOption = { id: string; label: string; description?: string; disabled?: boolean; note?: string };
export type TermChoice = { kind: "option"; option: TermOption } | { kind: "custom"; text: string };

/**
 * Searchable selector (WAI-ARIA 1.2 combobox with a listbox popup, built on
 * the existing Input; no new dependency). The last option is always "Add
 * '<typed>' as your own …", so a missing catalogue entry never stops the
 * user (D-064, D-065). Results are announced in a polite live region.
 */
export function TermCombobox({
  id,
  label,
  hint,
  noun,
  search,
  onPick,
  error,
  minChars = 2,
  debounceMs = 250,
  allowCustom = true,
}: {
  id: string;
  label: string;
  hint?: string;
  /** "skill" or "language": used in the custom option and announcements. */
  noun: string;
  search: (query: string) => Promise<TermOption[]>;
  onPick: (choice: TermChoice) => void;
  error?: string;
  minChars?: number;
  debounceMs?: number;
  /** Offer "Add … as your own" (profiles). Admin pickers turn it off. */
  allowCustom?: boolean;
}) {
  const listId = useId();
  const statusId = useId();
  const hintId = useId();
  const [query, setQuery] = useState("");
  const [options, setOptions] = useState<TermOption[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const [status, setStatus] = useState("");
  const request = useRef(0);

  const typed = query.trim();
  const longEnough = typed.length >= minChars;
  const canAddCustom = allowCustom && longEnough;
  const shown = longEnough ? options : [];
  const items: ({ kind: "option"; option: TermOption } | { kind: "custom" })[] = [
    ...shown.map((option) => ({ kind: "option" as const, option })),
    ...(canAddCustom ? [{ kind: "custom" as const }] : []),
  ];

  useEffect(() => {
    if (typed.length < minChars) return;
    const current = ++request.current;
    const timer = setTimeout(async () => {
      try {
        const found = await search(typed);
        if (current !== request.current) return;
        setOptions(found);
        setActive(-1);
        setStatus(
          found.length === 0
            ? allowCustom ? `No match in the list. You can add “${typed}” as your own ${noun}.` : `No match in the list.`
            : `${found.length} ${found.length === 1 ? "match" : "matches"}. Use the up and down arrow keys to choose${allowCustom ? `, or add your own ${noun}` : ""}.`,
        );
      } catch {
        if (current !== request.current) return;
        setOptions([]);
        setStatus(`Search is not available right now. You can still add “${typed}” as your own ${noun}.`);
      }
    }, debounceMs);
    return () => clearTimeout(timer);
  }, [typed, minChars, debounceMs, noun, search, allowCustom]);

  function choose(index: number) {
    const item = items[index];
    if (!item) return;
    if (item.kind === "option") {
      if (item.option.disabled) return;
      onPick({ kind: "option", option: item.option });
    } else {
      onPick({ kind: "custom", text: typed });
    }
    setOpen(false);
    setQuery("");
    setOptions([]);
    setActive(-1);
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      if (items.length === 0) return;
      setOpen(true);
      const step = e.key === "ArrowDown" ? 1 : -1;
      setActive((i) => (i + step + items.length) % items.length);
    } else if (e.key === "Enter") {
      if (open && active >= 0) {
        e.preventDefault();
        choose(active);
      }
    } else if (e.key === "Escape") {
      if (open) {
        e.preventDefault();
        setOpen(false);
        setActive(-1);
      } else {
        setQuery("");
      }
    }
  }

  const optionId = (i: number) => `${listId}-opt-${i}`;
  const expanded = open && items.length > 0;

  return (
    <div className="relative space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      {hint && (
        <p id={hintId} className="text-xs text-muted-foreground">
          {hint}
        </p>
      )}
      <Input
        id={id}
        role="combobox"
        type="text"
        autoComplete="off"
        aria-autocomplete="list"
        aria-expanded={expanded}
        aria-controls={listId}
        aria-activedescendant={expanded && active >= 0 ? optionId(active) : undefined}
        aria-describedby={[hint ? hintId : null, statusId].filter(Boolean).join(" ")}
        aria-invalid={error ? true : undefined}
        value={query}
        maxLength={80}
        onChange={(e) => {
          setQuery(e.target.value);
          setOpen(true);
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
        onKeyDown={onKeyDown}
      />
      <ul
        id={listId}
        role="listbox"
        aria-label={`${label} suggestions`}
        hidden={!expanded}
        className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-popover p-1 shadow-md"
      >
        {items.map((item, i) => {
          const isActive = i === active;
          if (item.kind === "custom") {
            return (
              <li
                key="__custom"
                id={optionId(i)}
                role="option"
                aria-selected={isActive}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => choose(i)}
                className={cn("cursor-pointer rounded-md border-t px-3 py-2.5 text-sm", isActive && "bg-secondary")}
              >
                Add “<span className="font-medium">{typed}</span>” as your own {noun}
              </li>
            );
          }
          const o = item.option;
          return (
            <li
              key={o.id}
              id={optionId(i)}
              role="option"
              aria-selected={isActive}
              aria-disabled={o.disabled || undefined}
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => choose(i)}
              className={cn(
                "rounded-md px-3 py-2.5 text-sm",
                o.disabled ? "cursor-not-allowed text-muted-foreground" : "cursor-pointer",
                isActive && "bg-secondary",
              )}
            >
              <span className="font-medium">{o.label}</span>
              {o.description && <span className="block text-xs text-muted-foreground">{o.description}</span>}
              {o.note && <span className="block text-xs">{o.note}</span>}
            </li>
          );
        })}
      </ul>
      <p id={statusId} role="status" aria-live="polite" className="sr-only">
        {longEnough ? status : ""}
      </p>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </div>
  );
}
