import Link from "next/link";

import { Logo } from "@/components/site/logo";
import { authNav, mainNav, site } from "@/lib/site";

export function SiteFooter() {
  return (
    <footer className="mt-auto bg-brand-navy text-white">
      <div className="mx-auto w-full grid max-w-6xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-3">
        <div className="space-y-3">
          <Logo />
          <p className="max-w-xs text-sm text-white/70">{site.tagline}</p>
        </div>
        <nav aria-label="Footer">
          <h2 className="text-sm font-semibold text-white">Explore</h2>
          <ul className="mt-3 grid grid-cols-2 gap-2 text-sm text-white/70">
            {mainNav.map((item) => (
              <li key={item.href}>
                <Link href={item.href} className="hover:text-white">
                  {item.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
        <div>
          <h2 className="text-sm font-semibold text-white">Account</h2>
          <ul className="mt-3 space-y-2 text-sm text-white/70">
            <li>
              <Link href={authNav.login.href} className="hover:text-white">
                {authNav.login.label}
              </Link>
            </li>
            <li>
              <Link href={authNav.register.href} className="hover:text-white">
                {authNav.register.label}
              </Link>
            </li>
          </ul>
        </div>
      </div>
      <div className="border-t border-white/10">
        <p className="mx-auto w-full max-w-6xl px-4 py-5 text-xs text-white/60 sm:px-6">
          {site.name} is owned and operated by the {site.owner} ({site.ownerShort}).
        </p>
      </div>
    </footer>
  );
}
