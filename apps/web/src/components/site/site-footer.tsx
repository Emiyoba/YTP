import { site } from "@/lib/site";

export function SiteFooter() {
  return (
    <footer className="mt-auto border-t bg-background">
      <p className="mx-auto w-full max-w-6xl px-4 py-5 text-xs text-muted-foreground sm:px-6">
        {site.name} is owned and operated by the {site.owner} ({site.ownerShort}). {site.poweredBy}.
      </p>
    </footer>
  );
}
