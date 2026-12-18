import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import type { NavIcon, NavItem } from "@/lib/workspace-nav";

export type AdminTool = { href: string; title: string; description: string; icon: NavIcon; group: string };

/**
 * The administration tools this person's permissions open. The landing page lists them as cards and
 * the sidebar as links (U2), from this one list, so the two never disagree.
 */
export function adminTools(user: SessionUser): AdminTool[] {
  const can = (permission: string) => hasPermission(user, permission);
  const tools: (AdminTool | false)[] = [
    can("users.view") && {
      href: "/app/admin/users",
      title: "Users",
      description: can("users.manage") ? "Find accounts, suspend or reactivate them, and manage roles." : "Find accounts and see their roles.",
      icon: "users",
      group: "People",
    },
    can("role_requests.review") && {
      href: "/app/admin/role-requests",
      title: "Role applications",
      description: "Approve or reject applications for Employer, Mentor and Training Partner roles.",
      icon: "roleRequests",
      group: "People",
    },
    can("organisations.verify") && {
      href: "/app/admin/organisations",
      title: "Organisation verification",
      description: "Review employer organisations' documents and decide whether to verify them.",
      icon: "verification",
      group: "Organisations and jobs",
    },
    can("opportunities.moderate") && {
      href: "/app/admin/opportunity-moderation",
      title: "Opportunity moderation",
      description: "Act on reports and automatic flags about postings and organisations, and decide requests for review.",
      icon: "flag",
      group: "Organisations and jobs",
    },
    can("skills.catalogue.manage") && {
      href: "/app/admin/skills",
      title: "Skills catalogue",
      description: "Maintain categories, skills and aliases, and review anonymous summaries of custom terms.",
      icon: "catalogue",
      group: "Catalogue and content",
    },
    can("content.moderate") && {
      href: "/app/admin/moderation",
      title: "Content moderation",
      description: "Restrict exact wordings in custom entries and decide review requests from users.",
      icon: "moderation",
      group: "Catalogue and content",
    },
    (can("mentorship.safeguarding") || can("mentorship.moderate")) && {
      href: "/app/admin/mentorship/safeguarding",
      title: "Mentorship safeguarding",
      description: can("mentorship.safeguarding")
        ? "Handle mentorship reports and read a reported mentorship while its report is open; every view is recorded."
        : "Handle mentorship reports: warn, hide or suspend, or close them without action.",
      icon: "safeguarding",
      group: "Mentorship",
    },
    can("mentorship.moderate") && {
      href: "/app/admin/mentorship/moderation",
      title: "Mentorship moderation",
      description: "Decide requests for review of mentorship decisions taken by other moderators.",
      icon: "decisions",
      group: "Mentorship",
    },
    can("mentorship.monitor") && {
      href: "/app/admin/mentorship/monitoring",
      title: "Mentorship monitoring",
      description: "See how mentorships are going: counts, quiet mentorships and check-in alerts, never what anyone wrote.",
      icon: "monitoring",
      group: "Mentorship",
    },
    can("mentorship.settings.manage") && {
      href: "/app/admin/mentorship/settings",
      title: "Mentorship settings",
      description: "Set when quiet mentorships are nudged and flagged, and how often mentees are asked to check in.",
      icon: "sliders",
      group: "Mentorship",
    },
    can("mentorship.settings.manage") && {
      href: "/app/admin/mentorship/meeting-providers",
      title: "Meeting services",
      description: "Choose the online meeting services mentors may use for session links.",
      icon: "video",
      group: "Mentorship",
    },
    // M8.10 (N13): counts and states of the Learning Centre, never a learner.
    can("learning.monitor") && {
      href: "/app/admin/learning/dashboard",
      title: "Learning dashboard",
      description: "Courses, reviews, providers, cohorts, reports and learner totals at a glance. Small numbers are hidden.",
      icon: "monitoring",
      group: "Learning",
    },
    // M8.10 (N8 to N12): reports about courses, items and providers, and appeals.
    can("learning.moderate") && {
      href: "/app/admin/learning/moderation",
      title: "Learning moderation",
      description: "Look at reports about courses and providers, act with a reason, and decide appeals.",
      icon: "moderation",
      group: "Learning",
    },
    can("learning.review") && {
      href: "/app/admin/learning/reviews",
      title: "Course reviews",
      description: "Review courses sent by providers: approve and publish, ask for changes, or reject.",
      icon: "decisions",
      group: "Learning",
    },
    can("learning.providers.manage") && {
      href: "/app/admin/learning/providers",
      title: "Learning providers",
      description: "Approve or refuse organisations asking to offer courses, and suspend or reinstate providers.",
      icon: "learning",
      group: "Learning",
    },
    can("learning.providers.manage") && {
      href: "/app/admin/learning/categories",
      title: "Course categories",
      description: "Maintain the list of categories providers choose from for their courses.",
      icon: "catalogue",
      group: "Learning",
    },
    can("learning.providers.manage") && {
      href: "/app/admin/learning/video-hosts",
      title: "Video hosts",
      description: "Choose which video sites course video links may come from.",
      icon: "video",
      group: "Learning",
    },
    can("learning.certificates.manage") && {
      href: "/app/admin/learning/certificates",
      title: "Certificates",
      description: "Find a certificate by reference, revoke or reissue it, and decide appeals.",
      icon: "verification",
      group: "Learning",
    },
    can("talent.registry.view") && {
      href: "/app/admin/registry",
      title: "Talent registry",
      description: "Search young people and open profiles or documents, giving a recorded reason each time.",
      icon: "registry",
      group: "Registry",
    },
    can("registry.audit.view") && {
      href: "/app/admin/registry/access-log",
      title: "Registry access log",
      description: "See every registry search, profile and document access, with the staff account and reason.",
      icon: "accessLog",
      group: "Registry",
    },
    can("payments.view_all") && {
      href: "/app/admin/finance",
      title: "Finance",
      description: "Search payments, see credit histories, decide refunds, awards and adjustments, and review reconciliation.",
      icon: "finance",
      group: "Finance and audit",
    },
    can("audit.view") && {
      href: "/app/admin/audit",
      title: "Audit log",
      description: "Review sign-ins, account changes and administrative actions.",
      icon: "audit",
      group: "Finance and audit",
    },
  ];
  return tools.filter((tool): tool is AdminTool => tool !== false);
}

export function adminNavFor(user: SessionUser): NavItem[] {
  return [
    { href: "/app/admin", label: "Overview", icon: "overview", available: true, exact: true },
    ...adminTools(user).map((t) => ({ href: t.href, label: t.title, icon: t.icon, available: true, group: t.group })),
  ];
}
