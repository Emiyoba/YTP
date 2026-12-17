"use client";

import { CheckCircle2Icon, XCircleIcon } from "lucide-react";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import { quizRules } from "@/lib/courses";
import { API_ENROLMENTS, attemptHref, learningViewHref, type AttemptQuestion, type QuizAttempt } from "@/lib/enrolments";
import { goTo } from "@/lib/navigation";

const link = "inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2";

/**
 * M8.7: taking a quiz. Each choice is saved as the learner goes (K10); "Submit answers" asks for confirmation and
 * names the unanswered questions; the server marks it (K3, K4). The result shows right and wrong only once the quiz is
 * passed or every attempt is used (K9), and never which options are right. First data comes from the server page.
 */
export function QuizTaking({ enrolment, initial }: { enrolment: string; initial: QuizAttempt }) {
  const [a, setA] = useState(initial);
  const [saving, setSaving] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [confirm, setConfirm] = useState(false);
  const [busy, setBusy] = useState(false);
  const base = `${API_ENROLMENTS}/${enrolment}/attempts/${a.id}`;
  const open = a.status === "started";
  const unanswered = a.questions.filter((q) => q.chosen.length === 0).map((q) => q.number);

  async function choose(q: AttemptQuestion, optionIds: string[]) {
    setSaving(q.id);
    setError(null);
    setSaved(null);
    // Shown at once; the server's answer replaces it.
    setA((cur) => ({ ...cur, questions: cur.questions.map((x) => (x.id === q.id ? { ...x, chosen: optionIds } : x)) }));
    try {
      const { data } = await api.put<{ data: QuizAttempt }>(`${base}/answers/${q.id}`, { option_ids: optionIds });
      setA(data);
      setSaved(`Answer to question ${q.number} saved.`);
    } catch (err) {
      setError(describeError(err));
    } finally {
      setSaving(null);
    }
  }

  async function submit() {
    setBusy(true);
    setError(null);
    try {
      const { data } = await api.post<{ data: QuizAttempt }>(`${base}/submit`);
      setA(data);
      setConfirm(false);
      window.scrollTo({ top: 0 });
    } catch (err) {
      setError(describeError(err));
    } finally {
      setBusy(false);
    }
  }

  async function again() {
    setBusy(true);
    setError(null);
    try {
      const { data } = await api.post<{ data: QuizAttempt }>(`${API_ENROLMENTS}/${enrolment}/items/${a.quiz.item_id}/attempts`);
      goTo(attemptHref(enrolment, data.id));
    } catch (err) {
      setError(describeError(err));
      setBusy(false);
    }
  }

  const q = a.quiz;
  const canTryAgain = !open && !q.passed && !q.out_of_attempts;
  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <p className="text-sm text-muted-foreground">
          Attempt {a.attempt_no}
          {q.max_attempts !== null && ` of ${q.max_attempts}`} · {quizRules(q)} · {a.questions.length === 1 ? "1 question" : `${a.questions.length} questions`}
        </p>
      </header>

      {!open && (
        <section aria-labelledby="result-heading" className="space-y-2 rounded-xl border bg-card p-4">
          <h2 id="result-heading" className="text-lg font-semibold text-brand-navy">
            {a.passed ? "You passed" : "Not passed this time"}
          </h2>
          <p className="text-sm">
            Your score: {a.score}%. The pass mark is {q.pass_mark}%.
          </p>
          {a.passed && <p className="text-sm">This quiz now counts as done in your course.</p>}
          {!a.passed && q.out_of_attempts && <p className="text-sm">You&apos;ve used all your attempts at this quiz.</p>}
          {!a.passed && !q.out_of_attempts && q.max_attempts !== null && (
            <p className="text-sm">
              You have {q.max_attempts - q.attempts_used} of {q.max_attempts} attempts left.
            </p>
          )}
          {!a.reveal && <p className="text-sm text-muted-foreground">You&apos;ll see which questions you got right once you pass the quiz or use every attempt.</p>}
          <div className="flex flex-wrap gap-2 pt-1">
            {canTryAgain && (
              <Button type="button" className="min-h-11" disabled={busy} onClick={again}>
                {busy ? "Opening…" : "Try again"}
              </Button>
            )}
            {/* A plain link (full load): the learning view kept from earlier would show the quiz as not yet done. */}
            <a href={learningViewHref(enrolment, q.item_id)} className={link}>
              Back to the course
            </a>
          </div>
        </section>
      )}

      <div className="space-y-2" aria-live="polite">
        {error && <FormMessage tone="error">{error}</FormMessage>}
        {saved && open && <p className="text-sm text-muted-foreground">{saved}</p>}
      </div>

      <form
        aria-label={`Quiz: ${q.title}`}
        onSubmit={(e) => {
          e.preventDefault();
          setConfirm(true);
        }}
        className="space-y-4"
        noValidate
      >
        {a.questions.map((question) => (
          <QuestionBlock key={question.id} question={question} total={a.questions.length} open={open && !busy} saving={saving === question.id} reveal={a.reveal} onChoose={(ids) => choose(question, ids)} />
        ))}
        {open &&
          (confirm ? (
            <div role="alertdialog" aria-labelledby="confirm-heading" className="space-y-2 rounded-xl border p-4">
              <h2 id="confirm-heading" className="font-semibold">
                Submit your answers?
              </h2>
              {unanswered.length > 0 ? (
                <p className="text-sm">
                  {unanswered.length === 1 ? `Question ${unanswered[0]} is` : `Questions ${unanswered.join(", ")} are`} not answered. Unanswered questions count as wrong.
                </p>
              ) : (
                <p className="text-sm">Every question is answered. You can&apos;t change your answers afterwards.</p>
              )}
              <div className="flex flex-wrap gap-2">
                <Button type="button" className="min-h-11" disabled={busy || saving !== null} onClick={submit}>
                  {busy ? "Submitting…" : "Yes, submit"}
                </Button>
                <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirm(false)}>
                  Keep answering
                </Button>
              </div>
            </div>
          ) : (
            <Button type="submit" className="min-h-11" disabled={busy}>
              Submit answers
            </Button>
          ))}
      </form>
    </div>
  );
}

function QuestionBlock(props: { question: AttemptQuestion; total: number; open: boolean; saving: boolean; reveal: boolean; onChoose: (ids: string[]) => void }) {
  const { question: q } = props;
  const multi = q.kind === "several";
  const name = `q-${q.id}`;

  function toggle(id: string, checked: boolean) {
    if (!multi) return props.onChoose([id]);
    props.onChoose(checked ? [...q.chosen.filter((x) => x !== id), id] : q.chosen.filter((x) => x !== id));
  }

  return (
    <fieldset className="space-y-2 rounded-xl border bg-card p-4">
      <legend className="sr-only">
        Question {q.number} of {props.total}: {q.text}
      </legend>
      <p aria-hidden className="text-xs text-muted-foreground">
        Question {q.number} of {props.total}
        {multi && " · Choose every right answer"}
      </p>
      <p aria-hidden className="font-medium break-words">
        {q.text}
      </p>
      {multi && <p className="sr-only">Choose every right answer.</p>}
      <div className="space-y-1">
        {q.options.map((o) => (
          <label key={o.id} className="flex min-h-11 items-center gap-3 rounded-md px-2 text-sm hover:bg-muted/50">
            <input type={multi ? "checkbox" : "radio"} name={name} value={o.id} checked={q.chosen.includes(o.id)} disabled={!props.open} onChange={(e) => toggle(o.id, e.target.checked)} className="size-5 shrink-0" />
            <span className="break-words">{o.text}</span>
          </label>
        ))}
      </div>
      {props.saving && <p className="text-xs text-muted-foreground">Saving…</p>}
      {props.reveal && q.right !== undefined && (
        <div className="space-y-1 text-sm">
          <p className="flex items-center gap-2 font-medium">
            {q.right ? <CheckCircle2Icon aria-hidden className="size-4 text-green-700" /> : <XCircleIcon aria-hidden className="size-4 text-red-700" />}
            {q.right ? "You got this right." : q.chosen.length === 0 ? "Not answered." : "You got this wrong."}
          </p>
          {q.explanation && <p className="text-muted-foreground">{q.explanation}</p>}
        </div>
      )}
    </fieldset>
  );
}
