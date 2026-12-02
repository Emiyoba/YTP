import type { CvContent } from "@/lib/auth/types";
import { cn } from "@/lib/utils";

const month = new Intl.DateTimeFormat("en-GB", { month: "short", year: "numeric", timeZone: "UTC" });

/** "2024-01" → "Jan 2024". */
function fmt(value: unknown): string | null {
  if (typeof value !== "string" || !/^\d{4}-\d{2}$/.test(value)) return null;
  const [y, m] = value.split("-").map(Number);
  return month.format(new Date(Date.UTC(y, m - 1, 1)));
}

function period(start: unknown, end: unknown, current = false): string {
  return [fmt(start), current ? "Present" : fmt(end)].filter(Boolean).join(" – ");
}

function join(...parts: unknown[]): string {
  return parts.filter((p) => typeof p === "string" && p !== "").join(" · ");
}

const text = (v: unknown) => (typeof v === "string" ? v : "");

/**
 * An on-screen preview of a CV (M2 Stage 7, D-094), laid out like the PDF templates: single column,
 * no photo. All values are rendered as text (React escapes them).
 */
export function CvPreview({ content }: { content: CvContent }) {
  const modern = content.template === "modern";
  const contact = [content.contact.email, content.contact.phone, content.contact.location].filter(Boolean).join("  ·  ");
  const heading = cn("mt-5 border-b pb-1 text-sm font-bold uppercase tracking-wide", modern ? "border-[#0f5c7a] text-[#0f5c7a]" : "border-foreground");

  return (
    <article aria-label="CV preview" className={cn("rounded-xl border bg-white p-6 text-sm text-neutral-900 shadow-sm", modern && "font-sans")}>
      <h3 className={cn("text-2xl font-bold break-words", modern && "text-[#0f5c7a]")}>{content.contact.name}</h3>
      {content.headline && <p className="mt-1 text-base">{content.headline}</p>}
      {contact && <p className="mt-1 text-xs text-neutral-600 break-words">{contact}</p>}

      {content.summary && (
        <section>
          <h4 className={heading}>Profile</h4>
          <p className="mt-2 whitespace-pre-line">{content.summary}</p>
        </section>
      )}

      {content.sections.map((section) => (
        <section key={section.key}>
          <h4 className={heading}>{section.title}</h4>
          {section.on_request && <p className="mt-2">References available on request.</p>}
          <ul className="mt-2 space-y-2">
            {section.items.map((item, i) => (
              <li key={`${section.key}-${text(item.id) || i}`} className="break-words">
                {section.key === "experience" && (
                  <>
                    <p className="font-semibold">{join(item.title, item.organisation).replace(" · ", ", ")}</p>
                    <p className="text-xs text-neutral-600">{join(item.type, item.location, period(item.start, item.end, item.current === true))}</p>
                    {text(item.description) && <p className="mt-1 whitespace-pre-line">{text(item.description)}</p>}
                  </>
                )}
                {section.key === "education" && (
                  <>
                    <p className="font-semibold">
                      {text(item.qualification)}
                      {text(item.field_of_study) && ` in ${text(item.field_of_study)}`}
                    </p>
                    <p className="text-xs text-neutral-600">{join(item.institution, item.location, period(item.start, item.end), item.status)}</p>
                    {text(item.grade) && <p className="text-xs text-neutral-600">Result: {text(item.grade)}</p>}
                  </>
                )}
                {section.key === "certifications" && (
                  <>
                    <p className="font-semibold">{text(item.name)}</p>
                    <p className="text-xs text-neutral-600">{join(item.issuer, fmt(item.issued_on) ? `Issued ${fmt(item.issued_on)}` : null)}</p>
                  </>
                )}
                {section.key === "skills" && (
                  <p>
                    <span className="font-semibold">{text(item.name)}</span>
                    {text(item.proficiency) && <span className="text-neutral-600"> — {join(item.proficiency, item.experience).replace(" · ", ", ")}</span>}
                  </p>
                )}
                {section.key === "languages" && (
                  <p>
                    <span className="font-semibold">{text(item.name)}</span> <span className="text-neutral-600">— {text(item.level)}</span>
                  </p>
                )}
                {section.key === "projects" && (
                  <>
                    <p className="font-semibold">{text(item.title)}</p>
                    <p className="text-xs text-neutral-600">{join(item.type, item.role, period(item.start, item.end))}</p>
                    {text(item.description) && <p className="mt-1 whitespace-pre-line">{text(item.description)}</p>}
                  </>
                )}
                {section.key === "referees" && (
                  <>
                    <p className="font-semibold">{text(item.name)}</p>
                    <p className="text-xs text-neutral-600">{join(item.job_title, item.organisation, item.relationship)}</p>
                    <p className="text-xs text-neutral-600">{join(item.phone, item.email)}</p>
                  </>
                )}
                {section.key === "links" && (
                  <p>
                    <span className="font-semibold">{text(item.label)}</span> <span className="text-neutral-600">({text(item.kind)})</span>{" "}
                    <span className="text-xs break-all">{text(item.url)}</span>
                  </p>
                )}
              </li>
            ))}
          </ul>
        </section>
      ))}
      {content.sections.length === 0 && !content.summary && (
        <p className="mt-4 text-neutral-600">Nothing selected yet. Choose sections to include.</p>
      )}
    </article>
  );
}
