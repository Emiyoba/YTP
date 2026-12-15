"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  ActivityIcon,
  BadgeCheckIcon,
  BellIcon,
  BookOpenIcon,
  BriefcaseIcon,
  Building2Icon,
  CalendarIcon,
  ClockIcon,
  FileTextIcon,
  FlagIcon,
  GavelIcon,
  HandshakeIcon,
  HistoryIcon,
  IdCardIcon,
  InboxIcon,
  LandmarkIcon,
  LayersIcon,
  LayoutDashboardIcon,
  LockIcon,
  LibraryIcon,
  MenuIcon,
  MessageSquareIcon,
  ScrollTextIcon,
  SearchIcon,
  SettingsIcon,
  ShieldAlertIcon,
  ShieldIcon,
  SlidersHorizontalIcon,
  TagsIcon,
  UserCheckIcon,
  UsersIcon,
  VideoIcon,
  WalletIcon,
  type LucideIcon,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { Sheet, SheetClose, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { contextNav, currentItem, type NavContext, type NavIcon, type NavItem } from "@/lib/workspace-nav";
import { cn } from "@/lib/utils";

const icons: Record<NavIcon, LucideIcon> = {
  overview: LayoutDashboardIcon,
  profile: IdCardIcon,
  cvs: FileTextIcon,
  jobs: BriefcaseIcon,
  marketplace: HandshakeIcon,
  mentorship: UsersIcon,
  learning: BookOpenIcon,
  wallet: WalletIcon,
  settings: SettingsIcon,
  notifications: BellIcon,
  organisation: Building2Icon,
  users: UsersIcon,
  roleRequests: UserCheckIcon,
  verification: BadgeCheckIcon,
  flag: FlagIcon,
  catalogue: TagsIcon,
  moderation: ShieldIcon,
  safeguarding: ShieldAlertIcon,
  decisions: GavelIcon,
  monitoring: ActivityIcon,
  sliders: SlidersHorizontalIcon,
  video: VideoIcon,
  registry: SearchIcon,
  accessLog: ScrollTextIcon,
  finance: LandmarkIcon,
  audit: HistoryIcon,
  requests: InboxIcon,
  calendar: CalendarIcon,
  library: LibraryIcon,
  modules: LayersIcon,
  feedback: MessageSquareIcon,
  clock: ClockIcon,
  search: SearchIcon,
  privacy: LockIcon,
};

/** Items without a group first, then each group under its heading, in list order. */
function grouped(items: readonly NavItem[]): { group: string | null; items: NavItem[] }[] {
  const sections: { group: string | null; items: NavItem[] }[] = [];
  for (const item of items) {
    const group = item.group ?? null;
    const section = sections.find((s) => s.group === group);
    if (section) section.items.push(item);
    else sections.push({ group, items: [item] });
  }
  return sections.sort((a, b) => (a.group === null ? -1 : b.group === null ? 1 : 0));
}

function NavList({ items, onNavigate }: { items: readonly NavItem[]; onNavigate?: boolean }) {
  const pathname = usePathname() ?? "";
  const current = currentItem(pathname, items);

  return (
    <div className="flex flex-col gap-4">
      {grouped(items).map((section) => (
        <div key={section.group ?? "_"}>
          {section.group && (
            <p className="px-3 pb-1 text-[0.7rem] font-semibold uppercase tracking-wider text-muted-foreground">{section.group}</p>
          )}
          <ul className="flex flex-col gap-0.5">
            {section.items.map((item) => {
              const Icon = icons[item.icon];
              const isCurrent = item === current;
              const className = cn(
                "relative flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-foreground/75 transition-colors hover:bg-secondary hover:text-foreground",
                isCurrent &&
                  "bg-secondary text-brand-navy before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-full before:bg-brand-gold",
              );
              const content = (
                <>
                  <Icon aria-hidden="true" className={cn("size-4 shrink-0", isCurrent ? "text-primary" : "text-muted-foreground")} />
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
                      render={<Link href={item.href} aria-current={isCurrent ? "page" : undefined} className={className} />}
                    >
                      {content}
                    </SheetClose>
                  ) : (
                    <Link href={item.href} aria-current={isCurrent ? "page" : undefined} className={className}>
                      {content}
                    </Link>
                  )}
                </li>
              );
            })}
          </ul>
        </div>
      ))}
    </div>
  );
}

/**
 * Workspace navigation (D-031, U2): a persistent sidebar from the `lg` breakpoint, a menu button and
 * drawer below it. The drawer (Base UI dialog) traps focus, closes with Escape and closes when a link
 * is followed. Every workspace uses it with its own list (`lib/workspace-nav.ts`).
 */
export function WorkspaceSidebar({ label, items: base, context }: { label: string; items: readonly NavItem[]; context?: NavContext }) {
  const pathname = usePathname() ?? "";
  // U7a: items that depend on where the person is, such as one organisation's sections.
  const items = [...base, ...contextNav(context, pathname)];
  const current = currentItem(pathname, items);

  return (
    <>
      <aside className="hidden w-64 shrink-0 border-r bg-background lg:block">
        <nav aria-label={label} className="sticky top-16 max-h-[calc(100dvh-4rem)] overflow-y-auto p-4">
          <p className="px-3 pb-3 text-xs font-semibold text-brand-navy">{label}</p>
          <NavList items={items} />
        </nav>
      </aside>

      <div className="flex items-center gap-3 border-b bg-background px-4 py-2 lg:hidden">
        <Sheet>
          <SheetTrigger className={cn(buttonVariants({ variant: "outline", size: "sm" }), "min-h-11 gap-2 px-3")}>
            <MenuIcon aria-hidden="true" className="size-4" />
            Menu
          </SheetTrigger>
          <SheetContent side="left" className="w-72 overflow-y-auto">
            <SheetHeader>
              <SheetTitle>{label}</SheetTitle>
            </SheetHeader>
            <nav aria-label={label} className="px-2 pb-4">
              <NavList items={items} onNavigate />
            </nav>
          </SheetContent>
        </Sheet>
        {current && <span className="text-sm font-medium text-muted-foreground">{current.label}</span>}
      </div>
    </>
  );
}
