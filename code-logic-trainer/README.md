<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Default seeded accounts

The database seeder creates two admin accounts, one student account, and one professor account using the listed email addresses. Set unique passwords for all four accounts in the deployment environment or an untracked local `.env` file. Do not commit these values or use shared/default passwords.

Configure these variables:

```dotenv
DEFAULT_ADMIN_1_PASSWORD="a-unique-password-of-at-least-12-characters"
DEFAULT_ADMIN_2_PASSWORD="another-unique-password-of-at-least-12-characters"
DEFAULT_STUDENT_PASSWORD="a-unique-student-password-of-at-least-12-characters"
DEFAULT_PROFESSOR_PASSWORD="a-unique-professor-password-of-at-least-12-characters"
```

On Render, add these four variables in the web service's **Environment** settings before deploying. Use unique passwords of at least 12 characters; do not use `password123`.

The seeded accounts are `admin1@codelogic.com` (Admin One), `admin2@codelogic.com` (Admin Two), `student@codelogic.com` (Student User), and `professor@codelogic.com` (Professor User). These are login names, not mailboxes. Passwords are hashed before storage. Seeding is repeatable and does not reset passwords for accounts that already exist. Student accounts created by the seeder are approved and whitelisted. Seeded users should add a private recovery email in their profile before relying on password recovery.

Public registration asks for a personal email address, year level, student ID, and password, then creates a pending student account with a generated `@codelogic.com` login address. Year level and student ID are required for new registrations; their database columns remain nullable so legacy accounts continue to work until updated. The personal email is private and is used for account and password-recovery notifications. New login addresses are shown after registration and in the confirmation email. Professors and admins can review pending accounts in the user directory; professors may approve student accounts only after assigning the student to one of their classes, while only admins can change roles or suspend accounts. On `/professor/students`, professors can assign a registered student or active whitelisted email to one of their saved classes and filter the managed list by class. Pre-registration email assignments convert into the existing classroom-student pivot when the matching student registers. Approval also authorizes the student for the existing self-study whitelist gate. Live quizzes apply their saved session roster independently, including to approved students who are invited by email for only that session.

## Platform governance

The `super_admin` role is separate from teaching and routine account management. Regular admins can assign only student or professor roles; super admins can govern platform accounts and settings but cannot use professor quiz or grading routes. Create or recover super admins through Render Environment Variables and a redeploy, without paid Shell access; see [docs/SUPER_ADMIN_RECOVERY.md](docs/SUPER_ADMIN_RECOVERY.md). Super-admin actions are recorded in append-only audit logs, and the final active super admin cannot be demoted, suspended, or deleted. Provider health shows configuration status without revealing credentials.

The super-admin settings page can close public student registration, restrict student/professor email domains, and disable Cassie, Gemini, or Groq. The allowed-domain lists are empty by default (all domains allowed); provider keys remain private environment variables. Apply the included password-change, audit-log, and platform-settings migrations with `php artisan migrate --force` only against the intended deployment database after backup.

Students can view and update their own name, private recovery email, and optional age in their profile; their Code Logic login address, student ID, year level, and enrolled classes are shown there. Professors can manage name, recovery email, age, year level, student ID, and class for students connected to them through account attribution, an active whitelist entry, or one of their classrooms. Student quiz history combines completed self-study attempts with completed live-session participation records and uses saved question explanations where available.

## Analytics and progress

The analytics migration adds `analytics_events` for question views, submitted or changed answers, completed attempts, live tab-switch signals, and code-challenge runs. Event writes are scheduled after the HTTP response; failed writes are logged without changing quiz or challenge outcomes. Challenge telemetry stores pass/fail categories and challenge metadata, not submitted source code.

Professor quiz analytics are restricted to quizzes owned by the signed-in professor and students assigned through that professor's classrooms, active whitelist, or account attribution. CSV exports contain cohort aggregates only. Question, score-distribution, and language/topic breakdowns are suppressed until the cohort reaches five students; a tab-switch count is a monitoring signal and is not proof of misconduct. Self-study completion is completed attempts divided by started attempts; live completion is completed participants divided by joined participants.

Apply the analytics migration with the regular deployment migration command after backing up production. Student progress and professor reports use existing attempt, participant, and challenge records alongside the new event table; existing records are not rewritten or backfilled with historical response-time or challenge-run telemetry.

## Live sessions and monitoring

Live monitoring uses saved participant answers and server-calculated correctness. Accuracy is `correct / non-empty answered responses`; blank or unanswered questions are excluded from the accuracy denominator and reported separately. A participant score is withheld until submission, then shown as `correct / question count`.

Participant activity timestamps distinguish joining, opening the quiz, last activity, and submission. A started participant with no activity for more than two minutes is marked disconnected; an ended session marks every non-submitter disconnected. Reopening an active quiz refreshes activity. Professor session summaries, paginated rosters, participant details, and post-session CSV exports are restricted to the session owner. Default roster and export data omit email addresses and submitted answer contents. Tab-switch counts are subdued monitoring signals for review, not proof of misconduct.

Live session setup can snapshot one of the professor's saved classes (including assigned pre-registration emails), a manually selected list (including individually entered emails), or the professor's active whitelist. Email matching is case-insensitive. Session-specific invitations are checked on join, lobby status, quiz access, heartbeat, answer sync/submission, tab-switch reporting, and results access. Ending a session retains its participant and invitee history. The make-up designation and optional label are off by default. Existing live sessions without a saved roster retain their former global-whitelist access rule; this keeps sessions already in progress compatible during migration.

The live-session migrations backfill start/activity timestamps for existing in-progress and completed participants from their existing update/join times; completed records also receive a submitted timestamp. Later migrations add optional make-up metadata, session roster snapshots, and email-to-class assignments for pre-registration. Apply the migrations with the regular deployment migration process after reviewing and backing up the target database.

Existing users keep their current email value as their login address, and the migration copies existing non-`@codelogic.com` addresses into the private recovery field. Existing `@codelogic.com` logins are not treated as mailboxes; those users need to set a recovery email in their profile.

Before deploying the schema change, back up the production database. Then run the migration once against the intended database:

```bash
php artisan migrate --force
```

Do not use `migrate:fresh` on an existing deployment. The existing Docker `entrypoint.sh` also runs migrations at startup; choose either that deployment path or a controlled manual migration, and do not point either at production until you have reviewed the migration and backup.

The application queues registration and approval notifications. Configure a real Laravel mail transport and verified sender address, then run a persistent queue worker (for example, `php artisan queue:work --tries=3`) in the deployment environment. Password reset links expire after 60 minutes. Failed queue jobs should be monitored and retried after mail configuration issues are fixed.

Brevo is the recommended mail transport for Render. It sends through Brevo's HTTPS API, so it does not depend on SMTP ports or a custom domain. Verify the sender address you choose in Brevo, then configure the Render service environment with:

```dotenv
MAIL_MAILER=brevo
BREVO_API_KEY=your_brevo_api_key
MAIL_FROM_ADDRESS=your_verified_sender_address
MAIL_FROM_NAME="Code Logic Trainer"
```

You can use `BREVO_DSN=brevo+api://YOUR_API_KEY@default` instead of `BREVO_API_KEY` if you prefer a DSN. Keep the Brevo API key in Render's environment settings only; never commit or share it. After changing mail environment variables, restart or redeploy the web service and queue worker so Laravel reloads configuration. Password-reset users continue to receive an account-safe generic response; delivery failures are logged with sanitized diagnostics that exclude mail credentials, email addresses, and reset tokens. Resend remains available with `MAIL_MAILER=resend` and `RESEND_API_KEY`; Gmail SMTP is also available as an alternative.

After the migration and deployment, verify login and role-based pages, set private recovery email addresses for existing accounts that do not have one, configure/verify mail delivery, and ensure the queue worker is running. The migration keeps existing accounts approved to avoid locking them out. The student-profile migration adds nullable age/year-level/student-ID columns; existing students are not backfilled or blocked, and professors can complete legacy details. Existing creator attribution remains unchanged; new registrations using a professor-whitelisted personal email are attributed to that professor.

## Learning Laravel

### Student AI quiz generation on Render

Student topic quizzes and document quizzes use the configured AI provider order. Set `AI_PRIMARY_PROVIDER` and `AI_FALLBACK_PROVIDER` to `groq` or `gemini`; the default order is Groq, then Gemini. Long documents prefer Gemini when it is configured, then use the other enabled provider if generation fails transiently or returns invalid output. Each provider retries malformed quiz output once before fallback. Permanent provider errors are returned without trying another provider. `GROQ_API_KEY`, `GROQ_MODEL`, `GEMINI_API_KEY`, `GEMINI_MODEL`, and `GEMINI_API_URL` are read from Laravel configuration; provider feature defaults are controlled by `FEATURE_CASSIE_ENABLED`, `AI_GROQ_ENABLED`, and `AI_GEMINI_ENABLED`, and Super Admin platform settings can override those defaults. Never commit provider keys.

Run `php artisan ai:check` to report which providers are configured and whether their API endpoints are reachable. It does not display credentials. A configured provider's models endpoint is probed, so run the command intentionally in the target environment. A blank or zero question count requests automatic generation, up to 150 questions; requested counts must be between 1 and 150. Multiple-choice and fill-in-the-blank formats are supported. Both providers use the same strict question validation, and no quiz is saved unless the complete response is valid and duplicate-free. Fill-in-the-blank grading ignores case and repeated/leading/trailing whitespace but does not ignore punctuation. Student and professor AI generation is limited to three requests per user per minute.

Uploaded PDFs are stored on Laravel's configured `local` disk (currently rooted at `storage/app/private`) and are not linked through the public storage symlink. Text extraction uses the local PDF parser when it can read text; otherwise, the PDF itself is sent to Gemini for extraction. Extracted text is chunked and sent through the configured provider resolver for question generation. Review both providers' current data-handling terms before uploading sensitive material; this application does not configure or guarantee provider-side retention or training behavior. Only extracted document text and the quiz-generation instructions are sent for question generation; application credentials and session data are not included. The application currently has no document-retention cleanup job, and deleting a quiz does not delete its source PDF. The professor quiz page marks questions for which the AI recommends review, but there is no question-editing or publishing-approval workflow; professors should verify flagged questions before starting a live session.

Professor PDF submissions use a per-page idempotency key and the configured Laravel cache/lock store to avoid duplicate quiz records when the same form request is retried. The default cache store is database-backed and its cache/cache-lock tables are included in the application's migrations.

The quiz-format migration adds nullable source-document ownership for student uploads and defaulted quiz/question format columns, so existing quiz and question rows remain multiple-choice and usable. Back up the target database, then apply migrations in the intended environment:

```bash
php artisan migrate
```

For a controlled production deployment, use `php artisan migrate --force` only after review and backup. Do not use `migrate:fresh` on an existing database. Existing PDFs and quiz data are not backfilled or deleted; the new student document association is used only for newly generated document quizzes.
Rolling this migration back is blocked while student-owned PDF records exist, so preserve or explicitly handle those records before attempting a rollback.

Text extraction first uses the local PDF parser; Gemini receives the PDF only when local text extraction is unavailable. Numbered multiple-choice exams with an explicit answer key are parsed locally so selected questions retain their original A-D options and answer-key mapping. If the local parser rejects or cannot confidently match the exam, extracted text is chunked and sent through the configured provider resolver. The request limit is 150 questions, but generation never pads or duplicates questions if the source contains fewer. Add the provider variables shown in `.env.example` to the Render web service's **Environment** settings. The Render build caches Laravel configuration; changing environment values requires a redeploy so the service rebuilds configuration with the new values. The container startup also clears and rebuilds Laravel's configuration cache.

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
