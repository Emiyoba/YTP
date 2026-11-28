import { connection } from "next/server";

import { Badge } from "@/components/ui/badge";
import { getApiHealth, publicApiBaseUrl } from "@/lib/api";

const checkLabels: Record<string, string> = {
  app: "API application",
  database: "Database (PostgreSQL)",
  redis: "Cache and queues (Redis)",
  storage: "File storage (S3 / MinIO)",
};

/** Rendered per request: the result must never be cached or prerendered. */
export async function ApiStatus() {
  await connection();
  const health = await getApiHealth();

  if (!health.reachable) {
    return (
      <div role="status" className="rounded-lg border border-destructive/30 p-6">
        <h2 className="text-lg font-bold text-brand-navy">API unreachable</h2>
        <p className="mt-2 text-muted-foreground">
          The web app could not reach the API ({health.error}). Expected at{" "}
          <code>{publicApiBaseUrl()}</code>.
        </p>
      </div>
    );
  }

  return (
    <div role="status" className="space-y-6">
      <div className="flex flex-wrap items-center gap-3">
        <h2 className="text-lg font-bold text-brand-navy">API</h2>
        <StatusBadge ok={health.status === "ok"} okLabel="Operational" failLabel="Degraded" />
        {health.version && (
          <span className="text-sm text-muted-foreground">version {health.version}</span>
        )}
      </div>
      <ul className="divide-y rounded-lg border">
        {Object.entries(health.checks).map(([name, check]) => (
          <li key={name} className="flex items-center justify-between gap-4 px-4 py-3">
            <span>{checkLabels[name] ?? name}</span>
            <StatusBadge ok={check.status === "ok"} okLabel="OK" failLabel="Failing" />
          </li>
        ))}
      </ul>
      {health.timestamp && (
        <p className="text-sm text-muted-foreground">Checked at {health.timestamp} (UTC).</p>
      )}
    </div>
  );
}

function StatusBadge({ ok, okLabel, failLabel }: { ok: boolean; okLabel: string; failLabel: string }) {
  return ok ? (
    <Badge className="bg-emerald-600 text-white">{okLabel}</Badge>
  ) : (
    <Badge variant="destructive">{failLabel}</Badge>
  );
}
