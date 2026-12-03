import { EmailForm, PasswordForm, ProfileForm } from "@/components/app/account-forms";
import { MyRoleRequests } from "@/components/app/role-requests";
import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { InvitationsPanel } from "@/components/employer/invitations-panel";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { RequestableRole, RoleRequest } from "@/lib/auth/types";
import { getMyInvitations } from "@/lib/employer-data";

/**
 * Account settings content, shared by /app/account and /app/talent/settings
 * (D-031). Render inside <Suspense>: it reads the session.
 */
export async function AccountSettings({ next }: { next: string }) {
  const user = await requireUser({ next });
  const [requests, invitations] = await Promise.all([
    adminGet<{ data: RoleRequest[]; requestable: RequestableRole[] }>("/me/role-requests"),
    getMyInvitations(),
  ]);

  return (
    <>
      <WorkspaceHeading title="Account settings" intro="Manage your name, email address and password." />
      <div className="mx-auto grid w-full max-w-3xl gap-6 px-4 py-10 sm:px-6">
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
        {invitations.status === "ok" && (
          <InvitationsPanel initial={invitations.data.data} canAccept={invitations.data.can_accept} settingsHref={next} />
        )}
        <ProfileForm firstName={user.first_name} lastName={user.last_name} />
        <EmailForm email={user.email} verified={user.email_verified} />
        <PasswordForm />
      </div>
    </>
  );
}
