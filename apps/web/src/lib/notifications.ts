/** Server-side reads of the signed-in person's notifications (M3.8, D-113). Server Components only. */
import { adminGet } from "@/lib/auth/admin-data";
import type { NotificationsResponse, NotificationWorkspace } from "@/lib/auth/types";

export const getNotifications = (workspace: NotificationWorkspace, page = 1) =>
  adminGet<NotificationsResponse>(`/me/notifications?workspace=${workspace}&page=${page}`);
