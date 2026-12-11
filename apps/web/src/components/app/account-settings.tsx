import Link from "next/link";

import { EmailForm, PasswordForm, ProfileForm, TimeZoneForm } from "@/components/app/account-forms";
import { MyRoleRequests } from "@/components/app/role-requests";
import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { InvitationsPanel } from "@/components/employer/invitations-panel";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { RequestableRole, RoleRequest } from "@/lib/auth/types";
import { getMyInvitations } from "@/lib/employer-data";
import { SOURCE_LABEL, lastDay, lusakaDate, valueText, type Holding } from "@/lib/entitlements";

/**
 * Account settings content, shared by /app/account and /app/talent/settings
 * (D-031). Render inside <Suspense>: it reads the session.
 */
export async function AccountSettings({ next }: { next: string }) {
  const user = await requireUser({ next });
  const [requests, invitations, holdings, timeZone] = await Promise.all([
    adminGet<{ data: RoleRequest[]; requestable: RequestableRole[] }>("/me/role-requests"),
    getMyInvitations(),
    adminGet<{ data: Holding[] }>("/me/entitlements"),
    adminGet<{ data: { time_zone: string; zones: string[] } }>("/me/time-zone"),
  ]);

  return (
    <>
      <WorkspaceHeading title="Account settings" intro="Manage your name, email address and password." />
      <div className="mx-auto grid w-full max-w-3xl gap-6 px-4 py-10 sm:px-6">
        <section aria-labelledby="mentorship-heading" className="rounded-xl border bg-card p-5 sm:hidden">
          <h2 id="mentorship-heading" className="text-lg font-semibold text-brand-navy">
            Mentorship
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">Find a mentor, and see your requests and mentorships.</p>
          <Link href="/app/mentorship" className="mt-2 inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            Go to mentorship
          </Link>
        </section>
        <section aria-labelledby="roles-heading" className="rounded-xl border bg-card p-5 sm:p-6">
          <h2 id="roles-heading" className="text-lg font-semibold text-brand-navy">
            Your roles
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">Roles decide which workspaces you can open.</p>
          {user.roles.length === 0 ? (
            <p className="mt-4 text-sm">You have no workspace yet. Your applications below are waiting for review by the YTP team.</p>
          ) : (
            <ul className="mt-4 flex flex-wrap gap-2">
              {user.roles.map((role) => (
                <li key={role.slug} className="rounded-full border px-3 py-1 text-sm">
                  {role.name}
                </li>
              ))}
            </ul>
          )}
        </section>
        {requests.status === "ok" && (
          <MyRoleRequests requests={requests.data.data} requestable={requests.data.requestable} />
        )}
        {holdings.status === "ok" && holdings.data.data.length > 0 && <YourAllowances holdings={holdings.data.data} />}
        {invitations.status === "ok" && (
          <InvitationsPanel initial={invitations.data.data} canAccept={invitations.data.can_accept} settingsHref={next} />
        )}
        <ProfileForm firstName={user.first_name} lastName={user.last_name} />
        <EmailForm email={user.email} verified={user.email_verified} />
        <PasswordForm />
        {timeZone.status === "ok" && <TimeZoneForm timeZone={timeZone.data.data.time_zone} zones={timeZone.data.data.zones} />}
      </div>
    </>
  );
}

/**
 * What the person holds beyond the free defaults (M5a §1.4, D-139). Shown only while they hold a grant:
 * nothing on the personal side is limited yet, so an empty section would only be clutter.
 */
function YourAllowances({ holdings }: { holdings: Holding[] }) {
  return (
    <section aria-labelledby="allowances-heading" className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 id="allowances-heading" className="text-lg font-semibold text-brand-navy">
        Your allowances
      </h2>
      <p className="mt-1 text-sm text-muted-foreground">More than the free limits, given to your account by YTP for a time.</p>
      <ul className="mt-4 divide-y text-sm">
        {holdings.map((h) => (
          <li key={h.id} className="py-2">
            <span className="font-medium">
              {h.feature_name}: {valueText(h.value, h.unit, h.period)}
            </span>
            <span className="block text-muted-foreground">
              {h.started ? "" : `From ${lusakaDate(h.starts_at)} `}until {lastDay(h.ends_at)} · {SOURCE_LABEL[h.source]}
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}
