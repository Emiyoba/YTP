import Link from "next/link";

const links = [
  { href: "/app/admin/skills", label: "Skills" },
  { href: "/app/admin/skills/categories", label: "Categories" },
  { href: "/app/admin/catalogue-terms", label: "Custom terms" },
] as const;

/** Section links for catalogue administration (Stage 4.2). */
export function CatalogueNav({ current }: { current: (typeof links)[number]["href"] }) {
  return (
    <nav aria-label="Catalogue administration" className="flex flex-wrap gap-2 text-sm">
      {links.map((l) => (
        <Link
          key={l.href}
          href={l.href}
          aria-current={l.href === current ? "page" : undefined}
          className="rounded-full border px-3 py-1.5 aria-[current=page]:border-primary aria-[current=page]:text-primary"
        >
          {l.label}
        </Link>
      ))}
    </nav>
  );
}
