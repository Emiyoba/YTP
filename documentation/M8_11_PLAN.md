# M8.11 Detailed Plan: Security, Regression and Acceptance

**Version:** v1.0 (2026-12-18) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §7 tests, §9 acceptance, §10 gate),
`M8_1_DESIGN.md` v1.0 (D-214: §9 test plan), and M8.2 to M8.10 (M8.10 accepted, `800900` on `ytp` batch 49, D-264).
**Status:** **Approved** under the owner's standing approval for the rest of M8 (D-260), with E1 to E10 as recommended
(D-265). One part. **No migration**, so there is no `ytp` gate.

## 1. Goal

Show that M8 meets `M8_PLAN` §7 and §9 before the product owner's acceptance:

- every §7 scenario is tested;
- the M8 routes hold against outsiders;
- private text stays where it belongs;
- races can't create duplicates or pass a limit;
- every learner, provider and staff screen passes the phone and accessibility checks;
- nothing from M1 to M7 or the UI track has regressed.

## 2. What was inspected (2026-12-18, read-only)

| Area | Found | Effect on M8.11 |
|---|---|---|
| API tests | 11 learning test classes (95 tests) from M8.2 to M8.10, including the route-table suite `M8SecurityTest` (123 routes: 401 signed out; outsiders 403 or 404; no secret text) | Most of §7 is covered already. A traceability table shows where (E1) |
| Races | The database guards duplicates: a partial unique index on enrolments, unique `(enrolment, item, attempt_no)` on attempts, unique `(cohort, user)` on members, row locks in the services. **No test runs two requests at the same moment** (M7 has `MentorshipConcurrencyTest`; M8 has none) | `M8ConcurrencyTest` (E4) |
| Certificates | One per completion is held by a row lock on the enrolment and a "same certificate on a second tap" check. There is no unique index on `learning_certificates.enrolment_id`, because a reissue adds a row for the same enrolment | Tested under concurrency (E4); no schema change |
| Private text | The report's details (the reporter's words) and the certificate appeal text are private. Each is tested on its own screen, but nothing scans the whole database and the emails, as M7.11 V3 did | Private-text scan (E3) |
| Content | Tested already: infected files, signed links, view versus download, the video allow-list, hosts switched off. **Not tested:** a file over 5 MB offered as a course file, a signed link after it expires, and script in a text lesson | `M8ScenariosTest` (E5) |
| Talent discoverability | Learning never reads or writes `talent_profiles.visibility`, but no test says so | E5 |
| Browser specs | 9 M8 specs, each running axe, 44 px targets and no sideways scrolling at 390 px on the screens they visit. **Not checked at 390 px:** the admin Learning moderation list, the admin Learning dashboard, the admin certificates list, the organisation's Courses and Moderation pages, and the Partner course list | A sweep spec, `m8-11-sweep` (E7) |
| Report control (D-263) | The public course page carries no internal ids (M8.5, B6); reporting is in the learning view. A signed-in person who hasn't enrolled can report through the API with the course id | Decided in E6 |
| Browser groups not run during M8 | G3, G4, G6 and G7 (M7) have not run since M8.2 | Full G1 to G8 (E8) |

## 3. Decisions (E1 to E10; the recommended option is taken under D-260)

| # | Question | Decision | Why |
|---|---|---|---|
| **E1** | How is §7 shown to be covered? | A **traceability table** (§4) mapping each §7 scenario to the tests that cover it; new tests only for gaps | Most scenarios were tested in their own stage |
| **E2** | Route security | Keep **`M8SecurityTest`** reading the routes from the route table. Add a fifth outsider: a **learner enrolled in a different provider's course**. They hold an enrolment, an attempt and a certificate of their own, and they must reach none of this organisation's records | An enrolled learner is the most likely person to try someone else's ids |
| **E3** | Private text | In `M8SecurityTest`, after a full flow through the API: the **report details** are stored only in `learning_reports.details`, and the **certificate appeal text** only in `learning_certificates.appeal_text`. Every text and JSON column of every table is scanned, including audit, events, notifications and jobs. Neither appears in any email, nor in any answer the provider or the reported person gets | X24 and N6 checked from the outside, as M7.11 V3 did |
| **E4** | Races | **`M8ConcurrencyTest`** (forked processes, released together, as `MentorshipConcurrencyTest`). Each race has one good outcome: two enrolments at once give one; two completions of the same item give one mark and one "completed" event; two starts of the same quiz give one attempt, and the attempt limit is never passed; two certificate requests give one certificate; two people joining a cohort for its last place give one member | §7 "duplicate and simultaneous enrolments", "attempt limits under concurrency", "one certificate per completion under concurrency" |
| **E5** | Content and privacy gaps | **`M8ScenariosTest`**: a file over 5 MB is refused at upload and so can't become a course file; a signed file link stops working after it expires; script in a text lesson is stored and returned as plain text, and the web shows it as text (no `dangerouslySetInnerHTML` in learning components); enrolling, completing and getting a certificate leave `talent_profiles.visibility` unchanged | The §7 lines not yet tested |
| **E6** | Report control on the public course page | **No control on the public page.** Reporting stays in the learning view, for people who can see the content. A signed-in person who hasn't enrolled can still report through the API (N6 allows it). | Adding it would put internal ids on a public page (B6) or need a new route by slug: new scope. Only learners see the items, so reports come from them |
| **E7** | Accessibility on every screen | **`m8-11-sweep`** browser spec, using the M8 helpers: at 390 px it checks axe (WCAG 2.1 A and AA, no serious or critical issues), 44 px targets and no sideways scrolling on the six screens in §2 that were not checked at that width. It runs in G8b | §7 "on every learner, provider and staff screen" |
| **E8** | Regression | Full API suite. Web unit tests, lint, typecheck and build. **Browser groups G1 to G8, one at a time**, on `ytp_e2e`: G1 to G7 as M7.11, then G8a and G8b. Identity and fingerprints before and after every API run | §7 "Regression"; machine memory (D-093) |
| **E9** | Defects found | Fixed in M8.11 if inside `M8_PLAN`. Anything outside it is listed for the owner and not fixed | D-260 limits |
| **E10** | Acceptance | One final M8 report (in the acceptance record) lists every call I made under D-260, the known limitations and the open legal questions. **§9 item 11 (the owner's acceptance) stays with the product owner.** M8.12 (commercial design, a document only) follows and does not delay acceptance (X30) | As M7.11 V8 |

## 4. Traceability (`M8_PLAN` §7)

API classes are in `apps/api/tests/Feature/Learning`; browser specs in `apps/web/e2e`. **Bold** marks what M8.11 adds.

| §7 scenario | Covered by |
|---|---|
| **Permissions:** route-table suite: signed out 401; outsiders 403 or 404; no private text | `M8SecurityTest` (**plus the enrolled learner from elsewhere, E2**) |
| Learners cannot edit; trainers only their own courses | `CourseAuthoringTest` (readers, strangers); `M8SecurityTest` (trainer) |
| Reviewers never their own organisation's courses or ones they wrote | `CourseReviewTest`; `m8-4-review` |
| Organisations never see other organisations' learners | `EnrolmentTest` (providers see first names and progress only); `CohortTest`; `M8SecurityTest` |
| Keys never implied by membership | `LearningProvidersTest` (who gives which keys; mentorship and learning keys apart; revoking ends access) |
| **Content:** malicious files | `CourseAuthoringTest` (infected file never opens); `ClamAvScannerTest` |
| Invalid and oversized files | Documents upload rules (M2 Stage 6); **`M8ScenariosTest`** (over 5 MB, E5) |
| Unauthorised and expired downloads | `CourseAuthoringTest` (signed links); `EnrolmentTest` (other people's files); **`M8ScenariosTest`** (expired link) |
| Hosts outside the video allow-list refused | `CourseAuthoringTest` (items of each kind; hosts switched off; staff maintain hosts) |
| No script injection in text lessons | **`M8ScenariosTest`** (E5) |
| View-only files not offered for download | `EnrolmentTest` (view versus download links) |
| **Learning:** duplicate and simultaneous enrolments | `EnrolmentTest` (one per course); **`M8ConcurrencyTest`** |
| Completion only from required items | `EnrolmentTest` (progress from the learner's marks on required items) |
| Repeated and simultaneous completion requests | `EnrolmentTest`; **`M8ConcurrencyTest`** |
| Version pinning after a new version | `EnrolmentTest` (pinned to its version); `LearningNoticeTest` (new version told to older versions only) |
| Withdrawal | `EnrolmentTest` (withdraw and rejoin) |
| Cohort end dates | `CohortTest` (states; joining within places); `EnrolmentTest` (access ends, `ytp:learning-expire-enrolments`); `LearningNoticeTest` (7 days before) |
| **Quizzes:** no answer keys in any response | `QuizTest`; `M8SecurityTest` (question text and right answer never leak) |
| Attempt limits under concurrency | `QuizTest` (limits and edges); **`M8ConcurrencyTest`** |
| Pass marks; shuffling | `QuizTest` (pass mark at or above; marked on the server; question order per attempt) |
| **Certificates:** only eligible learners | `CertificateTest` (records and courses that issue nothing) |
| One certificate per completion under concurrency | `CertificateTest` (second tap); **`M8ConcurrencyTest`** |
| Tied to the version | `CertificateTest`; `QuizTest` |
| Verification: valid, revoked, replaced, deleted holder | `CertificateTest`; `m8-8-certificates` |
| No extra data on the public page; rate limits | `CertificateTest` (public fields only); `CatalogueTest` (public routes rate-limited) |
| Records cannot be altered | `CertificateTest` (the database keeps certificates as issued) |
| **Privacy:** sponsors and reporters see counts only, small numbers suppressed | `CohortTest` (counts-only reports; small counts); `LearningModerationTest` (dashboard) |
| Instructors see first names and progress only | `EnrolmentTest`; `CourseAuthoringTest` (instructors) |
| Learning never changes talent discoverability | **`M8ScenariosTest`** (E5) |
| Data download and deletion | the download and deletion tests in every class |
| Reports and appeals stay private | `LearningModerationTest`; **`M8SecurityTest`** (private-text scan, E3) |
| **Accessibility and devices** | every M8 spec; **`m8-11-sweep`** (E7) |
| Text summaries for every video | `CourseAuthoringTest` (summary required) |
| **Regression** | full API suite; web checks; G1 to G8 (E8) |

## 5. Not in M8.11

- New features or screens, including a Report control on the public course page (E6).
- Legal and data-protection questions (`M8_PLAN` §11) stay open for the owner.
- The test-selection proposal (`TEST_SELECTION_PROPOSAL.md`) stays a separate, unapproved proposal.
- M8.12, the commercial design document.

## 6. Done when

- The new tests pass.
- The full API suite, the web checks and G1 to G8 pass, with evidence.
- It is committed without a trailer.
- The final M8 report is written for the product owner's acceptance.

## 7. Build notes

- **E3** was built as its own class, **`M8PrivateTextTest`**, not inside `M8SecurityTest`. It needs real notifications
  (array mailer, sync queue) to read the emails, while `M8SecurityTest` fakes them.
- **E2** reshaped `M8SecurityTest`'s outsider loop into `assertReachesNothing()` and
  `assertNothingOfTheOrganisationChanged()`, so the existing outsider and the new enrolled learner share one check.
- **E4** runs as forked processes released together by a PostgreSQL advisory lock, outside the per-test
  transaction, like the earlier concurrency tests.
- **No product defect was found.** All three failures while writing the tests were mistakes in the tests:
  - Marking the optional item after completion is refused (409), so only required items are completed.
  - A new talent profile answers 201, not 200.
  - The notifications address is `/api/v1/me/notifications?workspace=learning`.
- **Two timing flakes outside M8, listed for the owner and not fixed (E9):**
  - `Entitlements\AllowanceRequestTest`, "one open request and at most three in thirty days" (M5a). It failed once in
    the full suite and passed 9 of 9 alone. `EntitlementRequest::latest()->value('id')` can tie on `created_at`; an
    id tiebreak, as in D-218, would fix it.
  - `m2-stage4-skills-languages`, "mobile: search and forms work without horizontal scrolling" (M2, G2). It timed
    out once waiting for the "Add a language" box and passed 6 of 6 alone. M8 did not touch that screen.
