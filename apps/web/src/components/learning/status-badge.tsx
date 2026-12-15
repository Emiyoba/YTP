import { Badge } from "@/components/ui/badge";
import { PROVIDER_STATUS_LABEL, providerStatusTone, type ProviderStatus } from "@/lib/learning";

export function ProviderStatusBadge({ status }: { status: ProviderStatus }) {
  return (
    <Badge variant="outline" className={providerStatusTone(status)}>
      {PROVIDER_STATUS_LABEL[status]}
    </Badge>
  );
}
