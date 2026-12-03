/**
 * Posting dates and time left before closing (D-109), in Lusaka time. Pure functions of `now`, so
 * the server renders them and the countdown component keeps them current.
 */
const TZ = "Africa/Lusaka";
const DAY = 86_400_000;
const HOUR = 3_600_000;
const MINUTE = 60_000;

const dayKey = (d: Date) => new Intl.DateTimeFormat("en-CA", { timeZone: TZ }).format(d);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? "" : "s"}`;

export const formatDayLusaka = (iso: string) => new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: TZ }).format(new Date(iso));

const formatTime = (iso: string) => new Intl.DateTimeFormat("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: TZ }).format(new Date(iso));

/** "Posted today", "Posted yesterday", "Posted 5 days ago", or "Posted 3 Dec 2026" after a month. */
export function postedText(publishedAt: string, now: Date = new Date()): string {
  const published = new Date(publishedAt);
  const days = Math.round((Date.parse(dayKey(now)) - Date.parse(dayKey(published))) / DAY);
  if (days <= 0) return "Posted today";
  if (days === 1) return "Posted yesterday";
  if (days < 30) return `Posted ${days} days ago`;
  return `Posted ${formatDayLusaka(publishedAt)}`;
}

/** Posted in the last 3 days. */
export const isNew = (publishedAt: string | null, now: Date = new Date()) =>
  publishedAt !== null && now.getTime() - Date.parse(publishedAt) < 3 * DAY;

/** Open and closing within 7 days. */
export const isClosingSoon = (closesAt: string | null, now: Date = new Date()) => {
  if (!closesAt) return false;
  const left = Date.parse(closesAt) - now.getTime();
  return left > 0 && left <= 7 * DAY;
};

export type ClosingState = { open: boolean; urgent: boolean; text: string };

/**
 * Time left: days until the last 48 hours, then hours and minutes; the closing day says "today".
 * "Closes in 12 days · 15 Dec 2026", "Closes in 1 day 6 hours", "Closes today at 23:59 (in 3 hours
 * 20 minutes)", "Closed 3 Dec 2026".
 */
export function closingState(closesAt: string, now: Date = new Date()): ClosingState {
  const left = Date.parse(closesAt) - now.getTime();
  if (left <= 0) return { open: false, urgent: false, text: `Closed ${formatDayLusaka(closesAt)}` };
  const hours = Math.floor(left / HOUR);
  const minutes = Math.floor((left % HOUR) / MINUTE);
  const short = hours > 0 ? `${plural(hours, "hour")}${minutes ? ` ${plural(minutes, "minute")}` : ""}` : plural(Math.max(minutes, 1), "minute");
  if (dayKey(now) === dayKey(new Date(closesAt))) {
    return { open: true, urgent: true, text: `Closes today at ${formatTime(closesAt)} (in ${short})` };
  }
  if (left <= 2 * DAY) {
    const days = Math.floor(left / DAY);
    const rest = Math.floor((left % DAY) / HOUR);
    const text = days > 0 ? `${plural(days, "day")}${rest ? ` ${plural(rest, "hour")}` : ""}` : short;
    return { open: true, urgent: true, text: `Closes in ${text}` };
  }
  return { open: true, urgent: false, text: `Closes in ${plural(Math.ceil(left / DAY), "day")} · ${formatDayLusaka(closesAt)}` };
}
