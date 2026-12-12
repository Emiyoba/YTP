"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import { zonedTime, type MessageThread } from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";
import { useWork } from "./mentorship-work";
import { ReportButton } from "./report-button";

type Payload = { data: MessageThread; online_only_warning?: string | null };

const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";

/**
 * M7.8b (M7_8_PLAN §4.4, D-189, Q7 to Q11): the mentorship's conversation, between its mentor and mentee only.
 * The first data comes from the server page, which also marks it read (D-166); "Check for new messages"
 * reloads on request, nothing is fetched on mount or on a timer. The sender is never told whether a message
 * was read (Q11).
 */
export function MentorshipMessages({
  initial,
  other,
  timeZone,
}: {
  initial: MessageThread | null;
  other: string;
  timeZone: string;
}) {
  const { result, pending, run } = useWork();
  const [thread, setThread] = useState<MessageThread | null>(initial);
  const [body, setBody] = useState("");
  const [warning, setWarning] = useState<string | null>(null);

  const apply = (p: Payload) => setThread(p.data);

  function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!thread) return;
    void run(async () => {
      const p = await api.post<Payload>(`/mentorship/mentorships/${thread.mentorship_id}/messages`, { body });
      apply(p);
      setWarning(p.online_only_warning ?? null);
      setBody("");
      return "Message sent.";
    });
  }

  function withdraw(id: string) {
    void run(async () => {
      apply(await api.post<Payload>(`/mentorship/messages/${id}/withdraw`));
      return "Message withdrawn. The other person now sees that it was withdrawn.";
    });
  }

  function refresh() {
    if (!thread) return;
    void run(async () => {
      apply(await api.get<Payload>(`/mentorship/mentorships/${thread.mentorship_id}/messages`));
      return null;
    });
  }

  return (
    <div id="messages" className="scroll-mt-20">
      <Section
        id="mentorship-messages"
        title="Messages"
        description={`Only you and ${other} can read these messages: not organisations, programme staff or supporters. Text only; a message cannot be edited, but you can withdraw it in the first ${thread?.withdraw_minutes ?? 5} minutes.`}
      >
        {result && (
          <div className="mb-4">
            <FormMessage tone={result.tone}>{result.text}</FormMessage>
          </div>
        )}
        {warning && (
          <div className="mb-4">
            <FormMessage tone="error">{warning}</FormMessage>
          </div>
        )}
        {thread === null ? (
          <FormMessage tone="error">The messages could not be loaded. Please reload the page.</FormMessage>
        ) : (
          <>
            {thread.messages.length === 0 ? (
              <p className="text-sm text-muted-foreground">No messages yet.</p>
            ) : (
              <ol aria-label="Conversation" className="max-h-[32rem] space-y-3 overflow-y-auto">
                {thread.messages.map((m) => (
                  <li
                    key={m.id}
                    className={`rounded-lg border p-3 text-sm ${m.from_you ? "ml-6 bg-muted/40" : "mr-6"}`}
                  >
                    <p className="font-medium">
                      {m.sender}
                      <span className="ml-2 font-normal text-muted-foreground">{zonedTime(m.sent_at, timeZone)}</span>
                    </p>
                    {m.withdrawn ? (
                      <p className="mt-1 text-muted-foreground italic">Message withdrawn</p>
                    ) : (
                      <p className="mt-1 break-words whitespace-pre-line">{m.body}</p>
                    )}
                    {!m.from_you && (
                      <div className="mt-2">
                        <ReportButton targetType="message" targetId={m.id} what="this message" blockName={other} />
                      </div>
                    )}
                    {m.withdraw_until && (
                      <Button
                        type="button"
                        variant="outline"
                        className="mt-2 min-h-11"
                        disabled={pending}
                        onClick={() => withdraw(m.id)}
                      >
                        Withdraw message
                      </Button>
                    )}
                  </li>
                ))}
              </ol>
            )}
            <div className="mt-3">
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={refresh}>
                Check for new messages
              </Button>
            </div>
            {thread.can_write ? (
              <form aria-label="Send a message" className="mt-4 space-y-2" onSubmit={send}>
                <label htmlFor="message-new" className="block text-sm font-medium">
                  Your message to {other}
                </label>
                <textarea
                  id="message-new"
                  className={area}
                  rows={3}
                  required
                  maxLength={thread.max_length}
                  value={body}
                  onChange={(e) => setBody(e.target.value)}
                />
                <p className="text-xs text-muted-foreground">
                  Mentorship on YTP is online only. Never share a phone number, address or other contact details, and
                  never arrange to meet in person.
                </p>
                <Button type="submit" className="min-h-11" disabled={pending}>
                  Send message
                </Button>
              </form>
            ) : (
              <p className="mt-4 text-sm text-muted-foreground">
                This mentorship has ended. You can read the messages but not send new ones.
              </p>
            )}
          </>
        )}
      </Section>
    </div>
  );
}
