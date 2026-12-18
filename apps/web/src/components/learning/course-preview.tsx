import { CheckIcon, ExternalLinkIcon, FileTextIcon, PlayCircleIcon } from "lucide-react";
import type { ReactNode } from "react";

import { ITEM_KIND_LABEL, LEVEL_LABEL, QUESTION_KIND_LABEL, quizRules, SCAN_LABEL, type CourseItem, type CourseModule, type CourseProvider, type CourseQuiz, type CourseVersion } from "@/lib/courses";

const URL_PATTERN = /(https:\/\/[^\s<>"]+)/g;

/** C3: plain text shown with paragraphs, "- " bullet lines and https addresses as links. Never HTML. */
export function PlainText({ text }: { text: string }) {
  const blocks = text.split(/\n{2,}/);
  return (
    <div className="space-y-3 text-sm leading-relaxed">
      {blocks.map((block, b) => {
        const lines = block.split("\n");
        if (lines.every((l) => l.startsWith("- "))) {
          return (
            <ul key={b} className="list-disc space-y-1 pl-5">
              {lines.map((l, i) => (
                <li key={i}>{linkify(l.slice(2))}</li>
              ))}
            </ul>
          );
        }
        return (
          <p key={b} className="break-words whitespace-pre-line">
            {linkify(block)}
          </p>
        );
      })}
    </div>
  );
}

function linkify(text: string): ReactNode[] {
  return text.split(URL_PATTERN).map((part, i) =>
    i % 2 === 1 ? (
      <a key={i} href={part} target="_blank" rel="noopener noreferrer nofollow" className="break-all text-primary underline underline-offset-2">
        {part}
      </a>
    ) : (
      part
    ),
  );
}

function siteOf(url: string): string {
  try {
    return new URL(url).hostname.replace(/^www\./, "");
  } catch {
    return url;
  }
}

/** One item as a learner will see it (R6: videos open on the host's site, Z5). */
export function ItemView({ item, questions = true }: { item: CourseItem; questions?: boolean }) {
  return (
    <article aria-label={`${ITEM_KIND_LABEL[item.kind]}: ${item.title}`} className="space-y-2 rounded-lg border bg-card p-4">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h5 className="font-medium break-words">{item.title}</h5>
        <span className="text-xs text-muted-foreground">
          {ITEM_KIND_LABEL[item.kind]} · {item.required ? "Required" : "Optional"}
        </span>
      </div>
      {/* M8.10 (N8): authors and reviewers see what YTP hid. */}
      {item.hidden_by_ytp && (
        <p className="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-red-800">
          Hidden by YTP in this version. Learners can&apos;t open it. Remove or replace it in a new version.
        </p>
      )}
      {!item.hidden_by_ytp && item.hidden_earlier_in != null && (
        <p className="rounded-md border bg-muted px-3 py-2 text-sm">
          Copied from an item YTP hid in version {item.hidden_earlier_in}. Change or remove it before sending this version for review.
        </p>
      )}
      {item.kind === "text" && item.body && <PlainText text={item.body} />}
      {item.kind === "file" && item.file && (
        <p className="flex items-center gap-2 text-sm">
          <FileTextIcon aria-hidden className="size-4 shrink-0" />
          <span className="break-all">{item.file.name ?? "File"}</span>
          <span className="text-muted-foreground">
            · {item.file.mode === "view" ? "View in the browser (it can still be copied)" : "Downloadable"} · {SCAN_LABEL[item.file.scan_status]}
          </span>
        </p>
      )}
      {item.kind === "video" && item.url && (
        <>
          {item.summary && <PlainText text={item.summary} />}
          <a href={item.url} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center gap-2 text-sm text-primary underline underline-offset-2">
            <PlayCircleIcon aria-hidden className="size-4" />
            Watch on {item.video_host?.name ?? siteOf(item.url)} (opens another website)
          </a>
        </>
      )}
      {item.kind === "quiz" && item.quiz && <QuizView quiz={item.quiz} title={item.title} questions={questions} />}
      {item.kind === "link" && item.url && (
        <>
          {item.summary && <PlainText text={item.summary} />}
          <a href={item.url} target="_blank" rel="noopener noreferrer nofollow" className="inline-flex min-h-11 items-center gap-2 text-sm text-primary underline underline-offset-2">
            <ExternalLinkIcon aria-hidden className="size-4" />
            Opens another website: {siteOf(item.url)}
          </a>
        </>
      )}
    </article>
  );
}

/**
 * M8.7: a quiz's rules and questions. The right answers and explanations show only when the server sent them (the
 * provider's authors and YTP reviewers, K14); instructors see the questions without them.
 */
export function QuizView({ quiz, title, questions = true }: { quiz: CourseQuiz; title: string; questions?: boolean }) {
  const keys = quiz.questions.some((q) => q.options.some((o) => o.is_correct !== undefined));
  return (
    <div className="space-y-3">
      <p className="text-sm">{quizRules(quiz)}</p>
      {!questions ? null : quiz.questions.length === 0 ? (
        <p className="text-sm text-muted-foreground">No questions yet.</p>
      ) : (
        <ol aria-label={`Questions of ${title}`} className="space-y-3">
          {quiz.questions.map((q, n) => (
            <li key={q.id} className="space-y-1 rounded-md border p-3">
              <p className="text-sm font-medium break-words">
                {n + 1}. {q.text} <span className="font-normal text-muted-foreground">({QUESTION_KIND_LABEL[q.kind]})</span>
              </p>
              <ul className="space-y-1 pl-1 text-sm">
                {q.options.map((o) => (
                  <li key={o.id} className="flex items-start gap-2 break-words">
                    {o.is_correct ? <CheckIcon aria-hidden className="mt-0.5 size-4 shrink-0 text-green-700" /> : <span aria-hidden className="inline-block size-4 shrink-0" />}
                    <span>
                      {o.text}
                      {o.is_correct && <span className="font-medium text-green-800"> (right answer)</span>}
                    </span>
                  </li>
                ))}
              </ul>
              {keys && q.explanation && <p className="text-sm text-muted-foreground">Explanation: {q.explanation}</p>}
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}

const PREVIEW_NOTICE = "Preview: learners can't see this yet. Courses are published after YTP reviews them.";

/** A version as learners will see it once published (M8.3 preview; also the M8.4 review page). */
export function CoursePreview({ course, notice = PREVIEW_NOTICE }: { course: { provider: CourseProvider; version: CourseVersion; modules: CourseModule[] }; notice?: string | null }) {
  const v = course.version;
  return (
    <div className="space-y-6">
      {notice && (
        <p role="status" className="rounded-lg border border-dashed px-3 py-2 text-sm text-muted-foreground">
          {notice}
        </p>
      )}
      <header className="space-y-2">
        <h2 className="text-2xl font-semibold break-words text-brand-navy">{v.title}</h2>
        <p className="text-sm text-muted-foreground">
          {course.provider.public_name}
          {v.category && ` · ${v.category}`}
          {v.level && ` · ${LEVEL_LABEL[v.level]}`}
          {v.estimated_hours !== null && ` · about ${v.estimated_hours} hours`}
        </p>
        {v.summary && <p className="break-words">{v.summary}</p>}
      </header>
      {v.objectives.length > 0 && (
        <section aria-labelledby="preview-objectives" className="space-y-2">
          <h3 id="preview-objectives" className="font-semibold">
            What you will learn
          </h3>
          <ul className="list-disc space-y-1 pl-5 text-sm">
            {v.objectives.map((o, i) => (
              <li key={i} className="break-words">
                {o}
              </li>
            ))}
          </ul>
        </section>
      )}
      {v.prerequisites && (
        <section aria-labelledby="preview-before" className="space-y-1">
          <h3 id="preview-before" className="font-semibold">
            Before you start
          </h3>
          <PlainText text={v.prerequisites} />
        </section>
      )}
      {course.modules.length === 0 ? (
        <p className="text-sm text-muted-foreground">This course has no modules yet.</p>
      ) : (
        course.modules.map((m, mi) => (
          <section key={m.id} aria-label={`Module ${mi + 1}: ${m.title}`} className="space-y-3">
            <h3 className="text-lg font-semibold break-words">
              Module {mi + 1}: {m.title}
            </h3>
            {m.summary && <p className="text-sm text-muted-foreground">{m.summary}</p>}
            {m.lessons.map((l, li) => (
              <div key={l.id} className="space-y-2 border-l-2 pl-4">
                <h4 className="font-medium break-words">
                  Lesson {li + 1}: {l.title}
                </h4>
                {l.items.length === 0 ? <p className="text-sm text-muted-foreground">No items yet.</p> : l.items.map((i) => <ItemView key={i.id} item={i} />)}
              </div>
            ))}
          </section>
        ))
      )}
    </div>
  );
}
