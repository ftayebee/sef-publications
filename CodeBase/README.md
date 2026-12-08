# SEF Exam Care

Administration and question-authoring application for **sefexamcare.com**.

Phase 1 covers the admin/teacher dashboard, the academic hierarchy, the question bank (MCQ and CQ), the review workflow and the question-set builder. Exams, the student panel, subscriptions, e-commerce and the public site are later phases.

## Stack

| Layer | Choice |
| --- | --- |
| Backend | Laravel 12, PHP 8.2+ |
| Frontend | Inertia 2 + Vue 3 (TypeScript), Tailwind CSS 3, shadcn-vue / radix-vue components |
| Build | Vite 6 |
| Database | SQLite in development; migrations are portable to MySQL 8 / MariaDB |
| Tests | PHPUnit feature tests (`php artisan test`) |

Added for Phase 1: `symfony/html-sanitizer` (safe rich text), Tiptap (rich-text editor), KaTeX (maths), `vue-draggable-plus` (drag-and-drop ordering), `axios` (uploads and the set-builder feed).

## Setup

```bash
composer install
npm install
cp .env.example .env        # then set DB_* if you are not using SQLite
php artisan key:generate
php artisan migrate
php artisan db:seed         # academic structure; plus demo data in local/testing only
npm run build               # or: npm run dev
php artisan serve
```

To use MySQL (e.g. XAMPP), set `DB_CONNECTION=mysql`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `.env` before migrating.

### Accounts

- **Development:** `php artisan db:seed` creates `admin@sefexamcare.test`, `teacher@sefexamcare.test` and `teacher2@sefexamcare.test`. Their password is `SEED_USER_PASSWORD` from `.env` (see `.env.example`). `DemoSeeder` only runs in the `local` and `testing` environments.
- **Production:** create the first administrator with `php artisan examcare:create-admin you@example.com --name="Your Name"` (the password is prompted, never passed on the command line). Further teachers and admins are created from **Users** in the app.
- Public registration creates **student** accounts, which have no access to authoring.

### Scheduled task

`examcare:prune-attachments` runs daily (via Laravel's scheduler) and deletes uploads that were never attached to a saved question. Add the standard scheduler cron entry in production.

## Roles and permissions

Enforced on the server by route middleware (`role:`) and policies (`app/Policies`), never only by hiding links.

| | Admin | Teacher | Student |
| --- | --- | --- | --- |
| Dashboard | whole bank | own questions | placeholder |
| Categories / subjects / chapters / users | manage | – | – |
| Questions | all | own (any status) + read approved | – |
| Edit question | any (not archived) | own draft / rejected / approved | – |
| Review (approve / reject) | yes | – | – |
| Archive / restore | any | own draft or rejected | – |
| Question sets | all | own + read approved | – |

## Workflow rules

`Draft → Pending review → Approved / Rejected → (corrected) → Pending review`

- A draft only needs a category, subject, chapter and type. Everything else is required to submit. Both paths use the same rules (`app/Support/QuestionRules.php`).
- A pending question is locked for its author until an administrator decides.
- Rejection requires feedback, which the author sees on the question.
- **Editing an approved question:** a teacher's edit sends it back to *Pending review* (so published content never changes silently); an administrator's edit keeps it approved and is recorded in the history.
- An administrator's own submission is published directly.
- Every transition is written to `question_activities` (who, what, from/to status, feedback, when).
- Questions are archived, never hard-deleted. Academic content that is referenced by questions cannot be deleted, only deactivated.
- Question sets may only contain approved, non-archived questions of the set's subject.

## Configuration

Business rules that may change with exam patterns live in `config/examcare.php`: MCQ option limits, CQ part limits and default part marks, maximum marks, languages, tag limits, upload types and sizes, page sizes.

## Content safety

- Rich text is sanitized on save with an allow-list (`app/Support/RichText.php`); no attributes, links, scripts or embedded media survive.
- Options and CQ parts are stored and rendered as plain text. Maths is written as LaTeX between `$…$` and typeset by KaTeX.
- Uploads go to the private `local` disk under generated names, are type-checked from their contents, and are only served through an authorized controller route.
- `QuestionPresenter::student()` is the learner-safe representation for future phases: it never contains the correct option, explanations, marking guidance, reference files or review data.

## Tests

```bash
php artisan test
```

Covers access control, MCQ/CQ validation, drafts, the review workflow, filters and pagination, question sets and ordering, uploads, the academic hierarchy and the dashboard statistics.
