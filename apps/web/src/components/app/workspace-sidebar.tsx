"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  BookOpenIcon,
  BriefcaseIcon,
  FileTextIcon,
  HandshakeIcon,
  IdCardIcon,
  LayoutDashboardIcon,
  MenuIcon,
  SettingsIcon,
  UsersIcon,
  WalletIcon,
  type LucideIcon,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { Sheet, SheetClose, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { isCurrent, type TalentNavItem } from "@/lib/talent-nav";
import { cn } from "@/lib/utils";

const icons: Record<TalentNavItem["icon"], LucideIcon> = {
  overview: LayoutDashboardIcon,
  profile: IdCardIcon,
  cvs: FileTextIcon,
  jobs: BriefcaseIcon,
  marketplace: HandshakeIcon,
  mentorship: UsersIcon,
  learning: BookOpenIcon,
  wallet: WalletIcon,
  settings: SettingsIcon,
};

function NavList({ items, onNavigate }: { items: readonly TalentNavItem[]; onNavigate?: boolean }) {
  const pathname = usePathname() ?? "";

  return (
    <ul className="flex flex-col gap-1">
      {items.map((item) => {
        const Icon = icons[item.icon];
        const current = isCurrent(pathname, item);
        const className = cn(
          "flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-foreground/80 transition-colors hover:bg-secondary hover:text-foreground",
          current && "bg-secondary text-primary",
        );
        const content = (
          <>
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            <span className="flex-1">{item.label}</span>
            {!item.available && (
              <Badge variant="outline" className="text-[0.65rem] font-normal">
                Coming soon
              </Badge>
            )}
          </>
        );

        return (
          <li key={item.href}>
            {onNavigate ? (
              <SheetClose
                render={<Link href={item.href} aria-current={current ? "page" : undefined} className={className} />}
              >
                {content}
              </SheetClose>
            ) : (
              <Link href={item.href} aria-current={current ? "page" : undefined} className={className}>
                {content}
              </Link>
            )}
          </li>
        );
      })}
    </ul>
  );
}

/**
 * Workspace navigation (D-031): a persistent sidebar from the `lg` breakpoint,
 * a menu button and drawer below it. The drawer (Base UI dialog) traps focus,
 * closes with Escape and closes when a link is followed.
 */
export function WorkspaceSidebar({ label, items }: { label: string; items: readonly TalentNavItem[] }) {
  const pathname = usePathname() ?? "";
  const current = items.find((item) => isCurrent(pathname, item));

  return (
    <>
      <aside className="hidden w-64 shrink-0 border-r bg-background lg:block">
        <nav aria-label={label} className="sticky top-16 p-4">
          <NavList items={items} />
        </nav>
      </aside>

      <div className="flex items-center gap-3 border-b bg-background px-4 py-2 lg:hidden">
        <Sheet>
          <SheetTrigger className={cn(buttonVariants({ variant: "outline", size: "sm" }), "min-h-11 gap-2 px-3")}>
            <MenuIcon aria-hidden="true" className="size-4" />
            Menu
          </SheetTrigger>
          <SheetContent side="left" className="w-72">
            <SheetHeader>
              <SheetTitle>{label}</SheetTitle>
            </SheetHeader>
            <nav aria-label={label} className="px-2">
              <NavList items={items} onNavigate />
            </nav>
          </SheetContent>
        </Sheet>
        {current && <span className="text-sm font-medium text-muted-foreground">{current.label}</span>}
      </div>
    </>
  );
}
