import type { MyProfileView } from "@/lib/auth/types";

function formatDate(iso: string): string {
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(new Date(iso));
}

/**
 * Organisations that opened the young person's profile through talent search (M3.7): the
 * organisation's name and the date, never who in the organisation opened it.
 */
export function ProfileViews({ entries, total }: { entries: MyProfileView[]; total: number }) {
  return (
    <section aria-labelledby="profile-views-heading" className="rounded-xl border bg-card p-5">
      <h2 id="profile-views-heading" className="font-semibold text-brand-navy">
        Organisations that viewed your profile
      </h2>
      <p className="mt-1 text-sm text-muted-foreground">
        Each time a verified organisation opens your profile from talent search, it is listed here. Only you can see this list.
      </p>
      {entries.length === 0 ? (
        <p className="mt-3 text-sm">No organisation has opened your profile.</p>
      ) : (
        <>
          <ul className="mt-3 divide-y rounded-lg border text-sm" aria-label="Profile views">
            {entries.map((v) => (
              <li key={v.id} className="flex flex-wrap justify-between gap-2 px-4 py-2">
                <span className="break-words">{v.organisation ?? "An organisation"} viewed your profile</span>
                <span className="text-muted-foreground">{formatDate(v.viewed_at)}</span>
              </li>
            ))}
          </ul>
          {total > entries.length && <p className="mt-2 text-xs text-muted-foreground">Showing the latest {entries.length} of {total}.</p>}
        </>
      )}
    </section>
  );
}
