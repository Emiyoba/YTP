import Link from "next/link";

import { LogoutButton } from "@/components/auth/verification";
import { GuestNav } from "@/components/site/site-header";
import { getSession } from "@/lib/auth/session";

/**
 * The account area of the public header: the same signed-in details a person sees inside the app
 * (their name, a way back to their workspace, log out), or Log in and Register for visitors.
 */
export async function SessionNav() {
  const session = await getSession();
  if (session.status !== "authenticated") return <GuestNav />;
  const user = session.user;

  return (
    <nav aria-label="Account" className="flex items-center gap-2 sm:gap-4">
      <Link href="/app" className="inline-flex min-h-11 items-center rounded-md px-2 text-sm text-white hover:bg-white/10">
        My workspace
      </Link>
      <Link href="/app/account" className="hidden min-h-11 items-center text-sm text-white/80 hover:text-white md:inline-flex">
        {user.full_name}
      </Link>
      <LogoutButton className="text-white hover:bg-white/10 hover:text-white" />
    </nav>
  );
}
