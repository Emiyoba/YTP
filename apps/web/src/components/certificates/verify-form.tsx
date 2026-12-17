import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";

/** L6: type a reference. A plain GET form, so it works without scripts. */
export function VerifyForm({ initial = "" }: { initial?: string }) {
  return (
    <form method="get" action="/certificates/verify" aria-label="Check a certificate" className="space-y-3">
      <div className="space-y-1">
        <Label htmlFor="verify-reference">Reference</Label>
        <input
          id="verify-reference"
          name="reference"
          defaultValue={initial}
          maxLength={40}
          autoCapitalize="characters"
          spellCheck={false}
          placeholder="YTP-ABCD-EFGH-JKLM-NPQR"
          aria-describedby="verify-reference-hint"
          className="h-11 w-full rounded-md border bg-background px-3 font-mono text-sm"
        />
        <p id="verify-reference-hint" className="text-sm text-muted-foreground">
          It starts with YTP- and is printed under the name on the certificate.
        </p>
      </div>
      <Button type="submit" className="min-h-11">
        Check it
      </Button>
    </form>
  );
}
