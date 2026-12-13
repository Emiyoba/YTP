import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { hasPermission } from "@/lib/auth/routing";

export const metadata: Metadata = { title: "YTP Administration" };

export default function AdminWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin">
        {(user) => {
          const tools = [
            hasPermission(user, "users.view") && {
              href: "/app/admin/users",
              title: "Users",
              description: hasPermission(user, "users.manage")
                ? "Find accounts, suspend or reactivate them, and manage roles."
                : "Find accounts and see their roles.",
            },
            hasPermission(user, "role_requests.review") && {
              href: "/app/admin/role-requests",
              title: "Role applications",
              description: "Approve or reject applications for Employer, Mentor and Training Partner roles.",
            },
            hasPermission(user, "organisations.verify") && {
              href: "/app/admin/organisations",
              title: "Organisation verification",
              description: "Review employer organisations' documents and decide whether to verify them.",
            },
            hasPermission(user, "opportunities.moderate") && {
              href: "/app/admin/opportunity-moderation",
              title: "Opportunity moderation",
              description: "Act on reports and automatic flags about postings and organisations, and decide requests for review.",
            },
            hasPermission(user, "skills.catalogue.manage") && {
              href: "/app/admin/skills",
              title: "Skills catalogue",
              description: "Maintain categories, skills and aliases, and review anonymous summaries of custom terms.",
            },
            hasPermission(user, "content.moderate") && {
              href: "/app/admin/moderation",
              title: "Content moderation",
              description: "Restrict exact wordings in custom entries and decide review requests from users.",
            },
            (hasPermission(user, "mentorship.safeguarding") || hasPermission(user, "mentorship.moderate")) && {
              href: "/app/admin/mentorship/safeguarding",
              title: "Mentorship safeguarding",
              description: hasPermission(user, "mentorship.safeguarding")
                ? "Handle mentorship reports and read a reported mentorship while its report is open; every view is recorded."
                : "Handle mentorship reports: warn, hide or suspend, or close them without action.",
            },
            hasPermission(user, "mentorship.moderate") && {
              href: "/app/admin/mentorship/moderation",
              title: "Mentorship moderation",
              description: "Decide requests for review of mentorship decisions taken by other moderators.",
            },
            hasPermission(user, "mentorship.monitor") && {
              href: "/app/admin/mentorship/monitoring",
              title: "Mentorship monitoring",
              description: "See how mentorships are going: counts, quiet mentorships and check-in alerts, never what anyone wrote.",
            },
            hasPermission(user, "mentorship.settings.manage") && {
              href: "/app/admin/mentorship/settings",
              title: "Mentorship settings",
              description: "Set when quiet mentorships are nudged and flagged, and how often mentees are asked to check in.",
            },
            hasPermission(user, "mentorship.settings.manage") && {
              href: "/app/admin/mentorship/meeting-providers",
              title: "Meeting services",
              description: "Choose the online meeting services mentors may use for session links.",
            },
            hasPermission(user, "talent.registry.view") && {
              href: "/app/admin/registry",
              title: "Talent registry",
              description: "Search young people and open profiles or documents, giving a recorded reason each time.",
            },
            hasPermission(user, "registry.audit.view") && {
              href: "/app/admin/registry/access-log",
              title: "Registry access log",
              description: "See every registry search, profile and document access, with the staff account and reason.",
            },
            hasPermission(user, "payments.view_all") && {
              href: "/app/admin/finance",
              title: "Finance",
              description: "Search payments, see credit histories, decide refunds, awards and adjustments, and review reconciliation.",
            },
            hasPermission(user, "audit.view") && {
              href: "/app/admin/audit",
              title: "Audit log",
              description: "Review sign-ins, account changes and administrative actions.",
            },
          ].filter(Boolean) as { href: string; title: string; description: string }[];

          return (
            <>
              <WorkspaceHeading
                title="YTP Administration"
                intro={<>Welcome, {user.first_name}. Tools available to your role are listed below.</>}
              />
              <section aria-label="Administration tools" className="mx-auto w-full max-w-6xl px-4 pt-10 sm:px-6">
                <ul className="grid gap-4 sm:grid-cols-2">
                  {tools.map((tool) => (
                    <li key={tool.href}>
                      <Link
                        href={tool.href}
                        className="block rounded-xl border bg-card p-5 transition-colors hover:border-primary"
                      >
                        <h2 className="font-semibold text-brand-navy">{tool.title}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">{tool.description}</p>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
              <PlannedFeatures
                items={[
                  { title: "Marketplace moderation", description: "Review marketplace listings." },
                  { title: "Reports and analytics", description: "Platform reporting based on real usage data." },
                ]}
              />
            </>
          );
        }}
      </WorkspaceGate>
    </Suspense>
  );
}
