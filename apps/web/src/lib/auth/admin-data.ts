/** Server-side reads for the IAZ administration pages. Server Components only. */
import { serverApiGet } from "@/lib/auth/session";

export type AdminResult<T> =
  | { status: "ok"; data: T }
  | { status: "forbidden" }
  | { status: "not_found" }
  | { status: "error" };

export async function adminGet<T>(path: string): Promise<AdminResult<T>> {
  try {
    const res = await serverApiGet(path);
    if (res.status === 403 || res.status === 401) return { status: "forbidden" };
    if (res.status === 404) return { status: "not_found" };
    if (!res.ok) return { status: "error" };
    return { status: "ok", data: (await res.json()) as T };
  } catch {
    return { status: "error" };
  }
}

/** Build a query string from defined, non-empty values only. */
export function query(params: Record<string, string | undefined>): string {
  const q = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) if (v) q.set(k, v);
  const s = q.toString();
  return s ? `?${s}` : "";
}

export function first(value: string | string[] | undefined): string | undefined {
  return Array.isArray(value) ? value[0] : value;
}

export function formatDate(iso: string | null): string {
  if (!iso) return "—";
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(
    new Date(iso),
  );
}
