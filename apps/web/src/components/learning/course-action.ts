"use client";

import { useState } from "react";

import { ApiError, describeError } from "@/lib/api-client";

export type Message = { tone: "success" | "error" | "info"; text: string } | null;

/**
 * One pending flag, one message and field errors for a course editor section (M8.3). A 409 (someone else saved
 * first, C7) is shown as it comes from the server, with its "Reload" advice.
 */
export function useCourseAction() {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<Message>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  async function run(step: () => Promise<string | void>) {
    setPending(true);
    setMessage(null);
    setErrors({});
    try {
      const done = await step();
      if (done) setMessage({ tone: "success", text: done });
      return true;
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        const fields: Record<string, string> = {};
        for (const [k, v] of Object.entries(e.errors)) fields[k.split(".")[0]] = v[0];
        setErrors(fields);
        setMessage({ tone: "error", text: fields.limit ?? "Check the highlighted fields." });
      } else {
        // A plain Error is a check made in the browser (for example the file type); its message is for people.
        const local = e instanceof Error && !(e instanceof ApiError) && !(e instanceof TypeError);
        setMessage({ tone: "error", text: local ? e.message : e instanceof ApiError && e.status < 500 && e.status !== 429 ? e.message : describeError(e) });
      }
      return false;
    } finally {
      setPending(false);
    }
  }

  return { pending, message, setMessage, errors, run };
}
