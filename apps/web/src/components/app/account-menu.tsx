"use client";

import { BookOpenIcon, ChevronDownIcon, LogOutIcon, UserIcon, UsersIcon } from "lucide-react";
import Link from "next/link";
import { useState } from "react";

import { logOut } from "@/components/auth/verification";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLinkItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import type { SessionUser } from "@/lib/auth/types";

/** Up to two initials, from the first and last name the person gave. */
export function initials(user: Pick<SessionUser, "first_name" | "last_name" | "full_name">): string {
  const letters = [user.first_name, user.last_name].map((n) => n.trim().charAt(0)).join("");
  return (letters || user.full_name.trim().charAt(0) || "?").toUpperCase();
}

/**
 * The header account menu (U2): who is signed in, their account page, mentorship (open to every
 * signed-in account, M7.4) and Log out. No photo: the initials are drawn from the name (Y6).
 */
export function AccountMenu({ user }: { user: Pick<SessionUser, "first_name" | "last_name" | "full_name" | "email"> }) {
  const [leaving, setLeaving] = useState(false);

  async function leave() {
    setLeaving(true);
    await logOut();
    setLeaving(false);
  }

  return (
    <DropdownMenu>
      {/* Named by text, not aria-label (axe label-content-name-mismatch); "Account" keeps it apart from the phone "Menu" button. */}
      <DropdownMenuTrigger
        disabled={leaving}
        className="inline-flex min-h-11 items-center gap-2 rounded-lg px-1.5 text-sm text-white transition-colors hover:bg-white/10 disabled:opacity-60 data-popup-open:bg-white/10 sm:px-2"
      >
        <span aria-hidden="true" className="grid size-8 place-items-center rounded-full bg-brand-gold text-xs font-bold text-brand-navy ring-2 ring-white/20">
          {initials(user)}
        </span>
        <span className="sr-only">Account, {user.full_name}</span>
        <span aria-hidden="true" className="hidden max-w-40 truncate md:inline">
          {user.full_name}
        </span>
        <ChevronDownIcon aria-hidden="true" className="hidden size-4 text-white/70 sm:block" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-64">
        <div className="px-2.5 py-2">
          <p className="truncate font-semibold text-brand-navy">{user.full_name}</p>
          <p className="truncate text-xs text-muted-foreground">{user.email}</p>
        </div>
        <DropdownMenuSeparator />
        <DropdownMenuLinkItem render={<Link href="/app/account" />}>
          <UserIcon aria-hidden="true" />
          Account
        </DropdownMenuLinkItem>
        <DropdownMenuLinkItem render={<Link href="/app/mentorship" />}>
          <UsersIcon aria-hidden="true" />
          Mentorship
        </DropdownMenuLinkItem>
        <DropdownMenuLinkItem render={<Link href="/app/learning" />}>
          <BookOpenIcon aria-hidden="true" />
          Learning
        </DropdownMenuLinkItem>
        <DropdownMenuSeparator />
        <DropdownMenuItem onClick={leave} disabled={leaving}>
          <LogOutIcon aria-hidden="true" />
          Log out
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
