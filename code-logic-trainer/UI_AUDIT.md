# Student UI/UX audit

## Scope and evidence

This Phase 1 audit covers only the student dashboard/practice flow, quiz play and results, coding challenges, history, progress, profile, and live-quiz join.

- Playwright captured 30 local screenshots across 375, 768, and 1280px widths. The set includes the dashboard with its PDF builder expanded, quiz play, results, challenge list and editor, history, progress, profile, and join.
- The existing `e2e-screenshots/audit.json` contains 21 measurements across seven student routes and the same three widths: no page-level horizontal overflow and no browser console/page errors. At 375px, Progress has one intentionally scrollable score-trend container with a descriptive accessible label and visible focus outline.
- `baseline-detect.txt` records the requested `ui-craft-detect` run. It scanned **0 files** under `resources/views` (Blade templates were not recognized), so its “no patterns found” output is not evidence of a clean scan or a usable detector score.
- Findings below are based on the saved screenshots and the existing audit data. No app code or interaction behavior was changed.

## Critical

None observed in the available evidence.

## High

None observed in the available evidence. The core quiz, challenge, profile, and live-join paths are visible and usable in the captured mobile layouts.

## Medium

### M1 — Dashboard/practice: too many competing destinations

**Page:** Dashboard / practice (`resources/views/student/dashboard.blade.php`)

**Problem:** On mobile, the topic quiz form is followed by streak, NODE level, live join, quests, coding challenges, skill map, recent progress, and the PDF builder. The main quiz action is present, but the long stack makes the page feel like a sequence of dashboard cards rather than a clear practice loop.

**Fix:** Keep “resume” and “start a topic” as the primary choices. Surface one next goal, then group secondary stats, quests, and PDF options into compact or collapsible sections.

### M2 — Results: reward does not lead into a specific next step

**Page:** Quiz results (`resources/views/student/results.blade.php`)

**Problem:** The score ring and NODE reward are prominent, but the primary action is the generic “Return to practice.” The result does not connect the earned reward or missed topic to a clear next challenge.

**Fix:** Offer a contextual follow-up such as practicing the quiz’s weakest topic, while keeping answer review available and preserving the existing quiz flow.

### M3 — Progress: useful insights are spread across a long card stack

**Page:** My Progress (`resources/views/student/progress.blade.php`)

**Problem:** Mastery, next-up guidance, weekly comparison, difficulty scores, topic map, milestones, score trend, activity, and coding insights are stacked vertically. The page has a clear next-up card, but it takes repeated scrolling to connect it to the later evidence.

**Fix:** Lead with one compact progress summary and the next practice recommendation. Group secondary history and activity details so students can scan them when needed.

### M4 — Challenge editor: the mobile editor pushes its action below the first screen

**Page:** Challenge editor (`resources/views/student/challenges/show.blade.php`)

**Problem:** The editor’s 28rem minimum height occupies most of the initial 375px viewport; “Run tests” and the feedback/output panels appear below it. The editor is resizable, but the first run requires a substantial scroll.

**Fix:** Use a shorter mobile starting height and keep the run action close to the editor. Preserve the larger workspace at tablet/desktop widths.

### M5 — History: filter controls take substantial space before the attempts

**Page:** Quiz history (`resources/views/student/history.blade.php`)

**Problem:** On mobile, attempt type, date range, and difficulty filters occupy several rows before the learning timeline begins. This delays the content students came to review.

**Fix:** Keep the attempt-type choice visible and place date/difficulty refinements behind a clearly labeled filter disclosure.

## Low

No additional low-severity issues were confirmed from the available screenshots and measurements.

## Pages reviewed with no priority finding

- **Quiz play** (`resources/views/student/play.blade.php`): the question and answer choices stay focused; the “Click again to lock in” hint communicates the existing two-click interaction. Keep that behavior and do not add a lock-in button.
- **Challenges list** (`resources/views/student/challenges/index.blade.php`): challenge title, difficulty, and badge reward are easy to scan.
- **Profile** (`resources/views/profile/edit.blade.php`): the account forms are clearly labeled and separated. The profile was only viewed; no account or destructive action was used.
- **Join** (`resources/views/student/join.blade.php`): the quiz-code field and join action are direct and uncluttered.

## Top 5 changes

Ordered by impact on a fun, motivating student experience:

1. **Make results launch the next challenge.** Turn the score/reward moment into a clear, topic-aware practice step.
2. **Focus the dashboard on the next practice loop.** Prioritize resume/start and one goal; reduce the competing card stack.
3. **Make progress feel like a journey.** Bring mastery and the next action together, with secondary analytics available on demand.
4. **Shorten the mobile challenge setup.** Bring “Run tests” into reach sooner without shrinking the desktop coding workspace.
5. **Move secondary history filters out of the way.** Keep attempts visible sooner while retaining filter access.
