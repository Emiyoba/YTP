# M8.7 Detailed Plan: Quizzes

**Version:** v1.0 (2026-12-17) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.6, X14 to X16, X25), `M8_1_DESIGN.md`
v1.0 (D-214: R10, R11, R12, §5 access matrix, §6 quiz attempt states, §8 migration `800600_learning_quizzes`, §9 API
outline), `M8_3_PLAN.md` (C11), M8.6 (accepted D-245, `800500` on `ytp` batch 45, D-247).
**Status:** **Approved** by the product owner on 2026-12-17 with K1 to K15 as recommended (D-248). Nothing was built before this
approval. **Built and tested** (D-249, see §9); **accepted** (D-250). Migration `800600` reaches `ytp` only through the D-085 gates.

## 1. Goal

Courses can check what learners have understood:

- **Providers** add a **quiz** to a lesson, like any other item. A quiz has questions with one right answer, several
  right answers, or true or false, a pass mark and an attempt limit (X15). One quiz can be marked as the course's
  **final quiz**. It is the one that later decides a certificate of completion (X16, M8.8).
- **Reviewers** see the questions and the right answers when they review a version. Learners never get them (R11).
- **Learners** take the quiz in the learning view. The server marks it and keeps every attempt. Passing completes the
  quiz item, which counts towards progress like any required item (X14). A quiz can't be marked done by hand.
- **Providers and assigned instructors** see each learner's quiz results (passed or not, best score, attempts), never
  their answers (§5 access matrix).

**Not yet:** certificates and records of completion (M8.8), short answers marked by a person (later, `M8_PLAN.md`
§2), notices about quiz results (M8.10), timed quizzes and question banks.

## 2. What was inspected (2026-12-17, read-only)

| Area | Found | Effect on M8.7 |
|---|---|---|
| `ytp` | `800500` applied (batch 45); 0 courses, 0 enrolments | Nothing to convert |
| `learning_items` (`800200`) | `kind` `CHECK` is `text`, `file`, `video`, `link`; a per-kind shape `CHECK` fixes the columns each kind fills; `LearningItem::KINDS` matches | `800600` adds `quiz` to both `CHECK`s and its settings columns |
| Freezing (`800300`) | `learning_parts_frozen_guard` freezes modules, lessons and items once a version leaves draft | Questions and options get the same guard, so a published quiz can't change |
| New versions (`CourseReview::copy`) | Deep-copies modules, lessons and items with `copied_from_id` | Questions and options are copied too; `VersionDiff` shows quiz changes to reviewers |
| Readiness (`CourseReview::readiness`) | Sentences that block submission (files scanned, a required item, rights…) | Adds the quiz rules (K11) |
| "What it issues" (C11) | `ISSUES_OFFERED` is `record`, `none`; the `CHECK` already allows `certificate`; the editor says certificates open "when quizzes arrive" | K12 decides when the choice opens |
| Completion (M8.6) | `Enrolments::complete` inserts a self-mark for any item kind; `learning_completions_guard` checks the item is in the pinned version and the enrolment is active; `settle()` completes the enrolment when every required item is done | Quiz items are refused there; only a passed attempt completes them (K6), enforced by the trigger too |
| Rate limits | `learning-progress` 120 a minute per user | Answers and submissions use it |

## 3. Decisions (K1 to K15, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **K1** | Question types | **One answer** (choose one option), **several answers** (choose every right option) and **true or false**. 2 to 8 options a question; true or false always has exactly "True" and "False" | One answer only |
| **K2** | Size limits | 1 to 50 questions a quiz; question up to 1,000 characters, option up to 300, explanation up to 1,000; plain text like text items (C3). The M8.3 limit of 30 items a lesson still applies | No limits |
| **K3** | Marking | The server marks each question **right or wrong** (several answers: right only when exactly the right options are chosen, no part marks). Score = right ÷ questions, as a whole percentage rounded down. Every question counts the same. An unanswered question is wrong | Part marks for several answers |
| **K4** | Pass mark | Set per quiz, **50 to 100 %**, default **70 %**. Pass when the score is at or above it | A fixed pass mark for every quiz |
| **K5** | Attempts | Set per quiz: **1 to 10, or unlimited**, default **3**. Only submitted attempts count. One unsubmitted attempt at a time, which the learner can come back to. Once passed, no more attempts (the quiz is done) | Unlimited only |
| **K6** | What passing does | Passing records the quiz item as done (not "self-marked"), and the course completes as in M8.6 when every required item is done. A quiz item has no "Mark as done" and no undo; the database refuses a quiz completion without a passed attempt | Passing is only shown, never counted |
| **K7** | Running out of attempts | A required quiz not passed in the allowed attempts keeps the course **in progress**: "You've used all your attempts at this quiz." Leaving and rejoining the same version keeps the attempts (A8). A newer version, if the provider publishes one, starts fresh. Giving extra attempts is not in M8.7 | Providers may grant an extra attempt (a new screen and audit) |
| **K8** | Order | ~~Questions and~~ Options are **shuffled for each attempt** and the order is stored, so coming back shows the same order. True or false is never shuffled (True first). **Changed by D-271 (2026-12-20): questions keep the author's order.** | Author's order |
| **K9** | What the learner sees after submitting | Score and **passed or not**. Once they have **passed or used every attempt**, also which questions they got right or wrong and the author's explanations. The right options themselves are **never** sent (R11) | Show right and wrong after every attempt |
| **K10** | Saving answers | Answers are **saved as the learner goes** (each choice is sent), so a dropped connection on a phone loses nothing; "Submit answers" asks for confirmation and names the unanswered questions | Answers kept only in the browser until submit |
| **K11** | Rules before submitting a version (readiness) | Every quiz has at least one question; each question has enough options and the right number of right ones (one answer: exactly one; several answers: at least one); at most **one final quiz** a version, and it must be required | Check at marking time only |
| **K12** | "Certificate of completion" choice (C11) | M8.7 adds the **final quiz** but keeps the choice closed: "Certificate of completion" opens **with M8.8**, when YTP can issue it, so no course promises something YTP can't yet give. This moves C11's timing by one stage | Open the choice in M8.7, with the course page saying certificates follow |
| **K13** | What providers see | The Learners tab gains, for each quiz in the version: passed or not, best score, attempts used. Never the learner's answers (§5: scores only). No new counts in the course list | Answers too, to improve questions |
| **K14** | Reviewers | The review screen shows each question with its right options marked and the explanation; the version comparison lists quiz changes like any item (V14) | Reviewers see questions without the answers |
| **K15** | Records and deletion (X25) | Attempts are kept (R11) and can't change once submitted (database guard). The data download includes each attempt: date, score, passed, and the learner's own chosen options as text. Deleting an account deletes the learner's attempts with their enrolments | Keep anonymised attempts for question statistics |

## 4. Scope

### 4.1 Database: migration `2026_12_25_800600_learning_quizzes`

- **`learning_items`:** `kind` `CHECK` adds `quiz`; new columns `pass_mark` (50 to 100), `max_attempts` (1 to 10, or
  null for unlimited), `is_final` (boolean, default false). The shape `CHECK` gains a quiz branch: a quiz fills
  `pass_mark` only (no body, document, url, host or summary); other kinds leave `pass_mark` and `max_attempts` empty
  and `is_final` false.
- **`learning_quiz_questions`:** item (cascade), position (unique per item, deferrable), `kind` `CHECK` (`one`,
  `several`, `true_false`), `text`, `explanation` (nullable), `copied_from_id`.
- **`learning_quiz_options`:** question (cascade), position (unique per question, deferrable), `text`, `is_correct`,
  `copied_from_id`. `is_correct` is never in a learner response (§4.3).
- **`learning_quiz_attempts`:** enrolment (cascade), item (cascade), `attempt_no`, `status` `CHECK` (`started`,
  `submitted`), `question_order` (jsonb: questions and options in the order shown), `started_at`, `submitted_at`,
  `score`, `passed`. Unique (enrolment, item, attempt_no); partial unique index: one `started` attempt per enrolment
  and item.
- **`learning_quiz_answers`:** attempt (cascade), question, option; unique (attempt, option).
- **`learning_item_completions`:** gains `attempt_id` (nullable, references the passing attempt).
- **Triggers:**
  - questions and options join `learning_parts_frozen_guard`, so they freeze with their version;
  - a quiz item may be final only if it is required, and only one final quiz per version;
  - an attempt starts only on an active enrolment, for a quiz in its pinned version;
  - a submitted attempt and its answers never change; answers are accepted only while the attempt is `started`, for
    options of that attempt's questions;
  - `learning_completions_guard` gains: a completion of a quiz item needs a passed attempt of the same enrolment and
    item (`attempt_id`); other kinds have no `attempt_id`;
  - attempts are deleted only with their enrolment or course (cascade), as completions are in M8.6.
- `down()` refuses while any quiz item or attempt exists.

### 4.2 Backend (`Learning` module)

- **Authoring (`CourseStructure` and a new `QuizAuthoring`):** add and edit a quiz item (title, required, pass mark,
  attempts, final); add, edit, remove and reorder questions and options, through the same draft `revision` check
  (C7), limits (K2) and audit entries as other parts. `CourseReview::copy` copies questions and options;
  `VersionDiff` reports them; `readiness` adds the K11 sentences.
- **`Quizzes` (learner):**
  - `start(user, enrolment, item)`: under a lock; refuses if passed, out of attempts (K5, K7), access not full, or
    an attempt is already open (it returns that one); stores the shuffled order (K8);
  - `answer(user, attempt, question, options)`: replaces that question's chosen options while `started`;
  - `submit(user, attempt)`: under a lock; marks on the server (K3, K4); on a pass records the completion with
    `attempt_id` and calls the M8.6 `settle()` (K6); repeated or simultaneous submits mark once;
  - `result(user, attempt)`: score and passed; per-question right or wrong and explanations only once passed or out
    of attempts (K9).
- `Enrolments::complete` and `undo` refuse quiz items ("Pass the quiz to complete it.").
- **`CourseLearners`:** adds quiz results per learner (K13). **`LearningExport`:** adds attempts (K15).
- **Rate limits:** `learning-progress` for answers and submissions; `learning-writes` for starting an attempt.

### 4.3 API (`/api/v1`, `auth:sanctum`, `active`, `verified`)

| Routes | Who |
|---|---|
| `POST /learning/authoring/courses/{c}/items/{i}/questions`; `PUT`/`DELETE …/questions/{q}`; `POST …/questions/{q}/options`; `PUT`/`DELETE …/options/{o}`; `PUT …/items/{i}/questions/order` (questions and options in one request) | the course's authors (draft only) |
| `POST /learning/enrolments/{e}/quizzes/{i}/attempts` (start or resume); `GET …/attempts/{a}`; `PUT …/attempts/{a}/answers/{q}`; `POST …/attempts/{a}/submit` | the learner, own enrolment only (others get 404) |
| `GET /learning/enrolments/{e}` | unchanged route; quiz items show settings, attempts used and best result, never questions with keys |
| `GET /learning/authoring/courses/{c}/learners` | unchanged route; adds quiz results (K13) |
| Admin review and preview | unchanged routes; questions with right options for reviewers and authors (K14) |

**Key leak tests:** every learner response is checked for `is_correct`, `explanation` (before K9 allows it) and the
right options' ids. `M8SecurityTest` covers each new route: 401 signed out; other learners, other providers,
reviewers and administrators get 404 for someone else's attempt; no question text in error answers.

### 4.4 Web

- **Course editor, Structure:** "Quiz" joins the item kinds. A quiz opens its own editor with the settings (pass mark,
  attempts, "This is the final quiz"), its questions as a list with Move up, Move down, Edit and Remove, and each
  question's options with "Right answer" checkboxes (radio buttons for one answer). Readiness shows the K11 sentences.
- **Preview and review:** questions with the right options marked ("Right answer") and the explanation.
- **Learning view:** a quiz item shows the pass mark, attempts used of allowed, and "Start the quiz", "Continue the
  quiz" or the result. The quiz page puts each question in a fieldset with its legend (radios or checkboxes), saves
  each choice (K10), shows "Question 3 of 10", and "Submit answers" asks for confirmation naming unanswered
  questions. The result shows the score, passed or not, and (K9) right and wrong with explanations. No "Mark as done"
  on quizzes.
- **Learners tab:** quiz results per learner (K13).
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names differ from field labels (the quiz form
  is named after the quiz, not a question), gold never as body text, first data from the server page, full page
  load after submitting (as the M8.6 rejoin fix).

### 4.5 Tests

- **API (`ytp_test`, with the identity evidence):**
  - authoring: each question type, limits, draft-only, the frozen guard on a published version's questions, copy
    into a new version, the comparison, readiness (K11), one final quiz and it must be required;
  - marking: one answer, several answers (exact set only), true or false, unanswered, rounding, pass mark edges
    (69/70/71 %) (K3, K4);
  - attempts: limit, unlimited, one open attempt, simultaneous starts and submits make one attempt and one
    marking, resume keeps the order, no attempt after passing, out of attempts (K5, K7, K8);
  - completion: passing completes the item and the course; "Mark as done" and undo refused for quizzes; the
    trigger refuses a quiz completion without a passed attempt (K6);
  - leaks: no `is_correct` or right options in any learner response, before or after submitting; explanations
    only when K9 allows (R11);
  - access: paused and ended enrolments can't start or submit; another learner's attempt is 404;
  - the Learners tab shows results without answers (K13); data download and account deletion (K15);
    `M8SecurityTest` extended.
- **Web unit tests:** the quiz editor (types, right-answer controls, settings), the quiz page (saving, confirmation,
  unanswered), the result states, the learning view's quiz item states.
- **Browser (`ytp_e2e`):**
  - **G8a:** a trainer builds a quiz with all three question types, marks it final, sends the version; the reviewer
    sees the right answers and approves.
  - **G8b:** a learner fails a quiz, comes back, passes on the second attempt on a phone, and the course completes;
    the provider sees "Passed, 80 %, 2 attempts".
  - G8a goes from 13 to about 15 tests and G8b from 6 to about 8, inside the Z10 limit.
- **Regression:** the full API suite; browser groups G8a, G8b, G1, G2 and G5, one at a time.

## 5. Not in M8.7

- Certificates and records of completion, and the "Certificate of completion" choice (M8.8, K12).
- Extra attempts granted by providers (K7), timed quizzes, question banks or random subsets, images in questions,
  short answers marked by a person.
- Notices about results (M8.10); question statistics for providers (K15).

## 6. Estimate and delivery

About **1.5 weeks** (as re-estimated in `M8_1_DESIGN.md`), delivered as one stage with one migration (`800600`), one
commit for the build and one decision-log entry, then the owner's acceptance and the D-085 gates for `ytp`. No new
permission or role, so no seeder run.

## 7. Done when

1. Migration `800600` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8a and G8b (with the new quiz tests), G1, G2 and G5 pass.
3. Security: no learner response ever carries a right answer; marking happens only on the server; attempt limits
   hold under simultaneous requests; providers see scores, never answers.
4. The owner accepts M8.7; `800600` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide K1 to K15 (the recommended options, or others). K12 moves the C11 timing for "Certificate of completion"
   from M8.7 to M8.8.
3. Still for legal advice, unchanged (`M8_PLAN.md` §11): how long learning records, including quiz attempts, are
   kept. It doesn't block building.

## 9. Build notes (D-249)

Small differences from §4, none of which changes a decision:

| Plan | Built | Why |
|---|---|---|
| Separate routes for options (`POST …/questions/{q}/options`, `PUT`/`DELETE …/options/{o}`) | A question is saved whole with its options (`POST …/items/{i}/questions`, `PUT …/questions/{q}`), plus `DELETE …/questions/{q}` and `PUT …/items/{i}/questions/order` | One form per question in the editor, and the K1 rules (number of options, right answers) are checked on the whole question at once |
| Learner routes under `…/quizzes/{i}/attempts/{a}` | `POST …/enrolments/{e}/items/{i}/attempts` starts or resumes; `GET …/enrolments/{e}/attempts/{a}`, `PUT …/attempts/{a}/answers/{q}`, `POST …/attempts/{a}/submit` | An attempt id already names its quiz |
| Browser quiz tests split between G8a and G8b | One spec, `m8-7-quizzes`, in G8b (3 tests: building and reviewing, taking, the provider's view) | The tests share one course; G8b goes from 6 to 9 tests, G8a stays at 13 |
| Course owners | An organisation's owners, who read its courses, also see the right answers; instructors don't | Owners are part of the provider (`M8_1_DESIGN` §5 "provider author"); instructors only teach |
| Quiz page | `/app/learning/my/{enrolment}/quiz/{attempt}` | The attempt is shown and resumed from its own address |
