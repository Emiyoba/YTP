import Link from "next/link";

import { buttonVariants } from "@/components/ui/button";
import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

/**
 * Entry page: a clear way in, not a marketing site (IAZ has its own website).
 */
export default function EntryPage() {
  return (
    <section className="flex flex-1 items-center bg-gradient-to-b from-brand-navy to-brand-navy-700 text-white">
      <div className="mx-auto w-full max-w-3xl px-4 py-20 text-center sm:px-6">
        <p className="text-sm font-semibold uppercase tracking-wider text-brand-sky">{site.poweredBy}</p>
        <h1 className="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-5xl">{site.tagline}</h1>
        <p className="mx-auto mt-4 max-w-xl text-base text-white/80 text-pretty sm:text-lg">
          Sign in to your {site.name} account, or create one. Registration for young people is free.
        </p>
        <div className="mt-8 flex flex-wrap justify-center gap-3">
          <Link
            href="/login"
            className={cn(buttonVariants({ size: "lg" }), "h-11 bg-brand-blue px-6 text-white hover:bg-brand-blue/90")}
          >
            Log in
          </Link>
          <Link
            href="/register"
            className={cn(
              buttonVariants({ variant: "outline", size: "lg" }),
              "h-11 border-white/30 bg-transparent px-6 text-white hover:bg-white/10 hover:text-white",
            )}
          >
            Create an account
          </Link>
        </div>
      </div>
    </section>
  );
}
