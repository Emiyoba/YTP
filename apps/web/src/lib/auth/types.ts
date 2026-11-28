/** Shapes returned by the YTP API (apps/api MeResource / AdminUserResource). */

export type WorkspaceSlug = "talent" | "employer" | "client" | "mentor" | "partner" | "admin";

export type SessionUser = {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email: string;
  email_verified: boolean;
  status: "active" | "suspended";
  roles: { slug: string; name: string; workspace: WorkspaceSlug }[];
  permissions: string[];
  workspaces: { slug: WorkspaceSlug; name: string }[];
  active_workspace: WorkspaceSlug | null;
};

export type AdminUser = {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email: string;
  email_verified: boolean;
  status: "active" | "suspended";
  suspended_at: string | null;
  last_login_at: string | null;
  created_at: string | null;
  roles: { slug: string; name: string }[];
  can: { suspend: boolean; reactivate: boolean; assign_roles: boolean };
};

export type AdminRole = {
  slug: string;
  name: string;
  description: string;
  workspace: WorkspaceSlug;
  assignable: boolean;
};

export type AuditEntry = {
  id: string;
  action: string;
  actor: { id: string; name: string | null; email: string | null } | null;
  subject_type: string | null;
  subject_id: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  user_agent: string | null;
  created_at: string;
};

export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
};

/** A request for a role that needs IAZ approval (Employer, Mentor, Training Partner). */
export type RoleRequest = {
  id: string;
  role: { slug: string; name: string };
  status: "pending" | "approved" | "rejected";
  message: string | null;
  review_note: string | null;
  reviewed_at: string | null;
  created_at: string;
  user?: { id: string; full_name: string; email: string; email_verified: boolean };
  reviewer?: string | null;
};

export type RequestableRole = { slug: string; name: string; description: string };
