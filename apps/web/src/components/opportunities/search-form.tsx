import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import type { OpportunitySearch } from "@/lib/auth/types";
import { EXPERIENCE_LEVELS, WORK_ARRANGEMENTS } from "@/lib/postings";

const control = "min-h-11 w-full rounded-md border bg-background px-2 text-sm";

export const SORTS = [
  { value: "", label: "Best match when searching, otherwise newest" },
  { value: "newest", label: "Newest first" },
  { value: "closing", label: "Closing soonest" },
];

/**
 * Search, filters and sort (M3.4, D-109): a plain GET form, so it works without JavaScript. Shown
 * as a sidebar beside the results on wide screens.
 */
export function OpportunitySearchForm({ values, filters, action = "/opportunities" }: { values: Record<string, string | undefined>; filters: OpportunitySearch["filters"]; action?: string }) {
  const select = (name: string, label: string, options: { value: string; label: string }[], any: string | null = "Any") => (
    <div className="space-y-1.5">
      <Label htmlFor={`f-${name}`}>{label}</Label>
      <select id={`f-${name}`} name={name} defaultValue={values[name] ?? ""} className={control}>
        {any !== null && <option value="">{any}</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </div>
  );

  return (
    <form role="search" aria-label="Search opportunities" action={action} method="get" className="space-y-4 rounded-xl border bg-card p-5">
      <div className="space-y-1.5">
        <Label htmlFor="f-q">Search</Label>
        <Input id="f-q" name="q" type="search" defaultValue={values.q ?? ""} maxLength={100} placeholder="For example: accountant, solar" className="min-h-11" />
      </div>
      {select(
        "type",
        "Type",
        [
          { value: "job", label: "Jobs" },
          { value: "internship", label: "Internships" },
        ],
      )}
      {select("province", "Province", [{ value: "remote", label: "Remote only" }, ...filters.provinces.map((p) => ({ value: p.id, label: p.name }))], "Anywhere")}
      {select("arrangement", "Work arrangement", WORK_ARRANGEMENTS)}
      {select("experience", "Experience level", EXPERIENCE_LEVELS)}
      {select("industry", "Industry", filters.industries.map((i) => ({ value: i.id, label: i.name })))}
      {select("paid", "Paid or unpaid", [
        { value: "paid", label: "Paid" },
        { value: "unpaid", label: "Unpaid internships" },
      ])}
      <div className="flex min-h-11 items-center gap-3">
        <input id="f-closing" name="closing_soon" type="checkbox" value="1" defaultChecked={values.closing_soon === "1"} className="size-5" />
        <Label htmlFor="f-closing" className="font-normal">
          Closing within 7 days
        </Label>
      </div>
      {select("sort", "Sort by", SORTS, null)}
      <Button type="submit" className="min-h-11 w-full">
        Search
      </Button>
    </form>
  );
}
