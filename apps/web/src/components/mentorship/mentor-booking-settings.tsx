"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import { shortDate } from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";
import { useWork } from "./mentorship-work";

export type BookingSettings = {
  session_minutes: 30 | 45 | 60;
  days_off: string[];
};

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";

/** Session length and days off (L3, D-161). Mentees book free times made from these and the weekly times below. */
export function MentorBookingSettings({
  initial,
}: {
  initial: BookingSettings;
}) {
  const [minutes, setMinutes] = useState(String(initial.session_minutes));
  const [days, setDays] = useState(initial.days_off);
  const [day, setDay] = useState("");
  const { result, pending, errors, run } = useWork();
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      const saved = (
        await api.put<{ data: BookingSettings }>(
          "/mentorship/mentor-profile/booking",
          { session_minutes: Number(minutes), days_off: days },
        )
      ).data;
      setDays(saved.days_off);
      return "Booking settings saved.";
    });
  }
  function addDay() {
    if (day && !days.includes(day)) setDays([...days, day].sort());
    setDay("");
  }
  const dayError = Object.keys(errors?.errors ?? {}).find((k) =>
    k.startsWith("days_off"),
  );
  return (
    <Section
      id="booking"
      title="Booking"
      description="Your mentees can book a free time from your weekly times, 24 hours to four weeks ahead. Set the session length and any days you are away."
    >
      <form
        aria-label="Booking settings"
        onSubmit={onSubmit}
        className="space-y-4"
        noValidate
      >
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <div className="space-y-1">
          <label htmlFor="session-minutes" className="text-sm font-medium">
            Session length
          </label>
          <select
            id="session-minutes"
            className={input}
            value={minutes}
            onChange={(e) => setMinutes(e.target.value)}
          >
            <option value="30">30 minutes</option>
            <option value="45">45 minutes</option>
            <option value="60">60 minutes</option>
          </select>
        </div>
        <fieldset className="space-y-2">
          <legend className="text-sm font-medium">Days away</legend>
          {days.length === 0 ? (
            <p className="text-sm text-muted-foreground">None.</p>
          ) : (
            <ul className="space-y-2">
              {days.map((d) => (
                <li
                  key={d}
                  className="flex flex-wrap items-center gap-3 text-sm"
                >
                  {shortDate(`${d}T12:00:00Z`)}
                  <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={() => setDays(days.filter((x) => x !== d))}
                  >
                    Remove {shortDate(`${d}T12:00:00Z`)}
                  </Button>
                </li>
              ))}
            </ul>
          )}
          <div className="flex flex-wrap items-end gap-3">
            <div className="space-y-1">
              <label htmlFor="day-off" className="text-sm">
                Add a day away
              </label>
              <input
                id="day-off"
                type="date"
                className={input}
                value={day}
                onChange={(e) => setDay(e.target.value)}
              />
            </div>
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              onClick={addDay}
              disabled={!day}
            >
              Add day
            </Button>
          </div>
          {dayError && (
            <p className="text-sm text-destructive">
              {errors?.field(dayError)}
            </p>
          )}
        </fieldset>
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Save booking settings"}
        </Button>
      </form>
    </Section>
  );
}
