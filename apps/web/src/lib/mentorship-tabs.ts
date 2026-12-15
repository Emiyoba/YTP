/** The tabs of one mentorship (U6b, D-220): each has its own address (`?tab=`) and loads only its own data. */
export const WORK_TABS = [
  { id: "overview", label: "Overview" },
  { id: "sessions", label: "Sessions" },
  { id: "messages", label: "Messages" },
  { id: "materials", label: "Materials and modules" },
  { id: "actions", label: "Action items" },
  { id: "notes", label: "Notes and reflections" },
  { id: "timeline", label: "Timeline" },
] as const;

export type WorkTab = (typeof WORK_TABS)[number]["id"];

/** The tab named in the address; anything else is the Overview. */
export function workTab(value: string | string[] | undefined): WorkTab {
  const v = Array.isArray(value) ? value[0] : value;
  return WORK_TABS.find((t) => t.id === v)?.id ?? "overview";
}

export function workTabHref(mentorshipId: string, tab: WorkTab): string {
  return tab === "overview" ? `/app/mentorship/m/${mentorshipId}` : `/app/mentorship/m/${mentorshipId}?tab=${tab}`;
}

/** The tab an old section link (`#messages`, `#materials-heading`) points to; null when it is unknown. */
export function workTabForHash(hash: string): WorkTab | null {
  const h = hash.replace(/^#/, "").toLowerCase();
  if (h === "") return null;
  const rules: [RegExp, WorkTab][] = [
    [/message/, "messages"],
    [/session/, "sessions"],
    [/material|module/, "materials"],
    [/action/, "actions"],
    [/reflection|note/, "notes"],
    [/timeline/, "timeline"],
    [/agreement|goal|milestone|summary/, "overview"],
  ];
  return rules.find(([re]) => re.test(h))?.[1] ?? null;
}
