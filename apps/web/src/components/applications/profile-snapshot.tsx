import type { ProfileSnapshot } from "@/lib/auth/types";
import { SECTION_LABEL } from "@/lib/applications";

const text = (v: unknown) => (typeof v === "string" && v.trim() !== "" ? v : null);

/** One item of a profile section, in a line or two whatever its kind. */
function Item({ item }: { item: Record<string, unknown> }) {
  const title = text(item.title) ?? text(item.qualification) ?? text(item.name) ?? text(item.label) ?? text(item.kind) ?? "";
  const detail = [item.organisation, item.institution, item.issuer, item.level, item.type, item.role, item.field_of_study]
    .map(text)
    .filter(Boolean)
    .join(" · ");
  const dates = [text(item.start), item.current ? "now" : text(item.end)].filter(Boolean).join(" – ");
  return (
    <li>
      <span className="font-medium">{title}</span>
      {detail && <span className="text-muted-foreground"> · {detail}</span>}
      {dates && <span className="text-muted-foreground"> · {dates}</span>}
      {text(item.url) && <span className="block break-all text-muted-foreground">{text(item.url)}</span>}
    </li>
  );
}

/**
 * The profile sent with an application (M3.5): as other people see it, fixed at sending, and
 * self-declared (D-068).
 */
export function ProfileSnapshotView({
  snapshot,
  showContact = true,
  notice = "Profile information is self-declared by the applicant. Make your own assessment.",
}: {
  snapshot: Pick<ProfileSnapshot, "name" | "profile" | "sections"> & { email?: string };
  showContact?: boolean;
  notice?: string;
}) {
  const p = snapshot.profile;
  const sections = Object.entries(snapshot.sections).filter(([, items]) => items.length > 0);
  return (
    <div className="space-y-3 text-sm">
      <p className="rounded-md bg-secondary p-2 text-xs">
        {notice}
      </p>
      <div>
        <p className="font-semibold">{snapshot.name}</p>
        {showContact && <p className="break-all text-muted-foreground">{snapshot.email}</p>}
        {p?.headline && <p>{p.headline}</p>}
        {(p?.town || p?.province) && <p className="text-muted-foreground">{[p?.town, p?.province].filter(Boolean).join(", ")}</p>}
        {p?.bio && <p className="mt-1 whitespace-pre-line">{p.bio}</p>}
      </div>
      {sections.length === 0 ? (
        <p className="text-muted-foreground">No profile details were added.</p>
      ) : (
        sections.map(([key, items]) => (
          <div key={key}>
            <p className="font-medium text-brand-navy">{SECTION_LABEL[key] ?? key}</p>
            <ul className="space-y-1">
              {items.map((item, i) => (
                <Item key={String(item.id ?? i)} item={item} />
              ))}
            </ul>
          </div>
        ))
      )}
    </div>
  );
}
