# Code Review — eRAS

First reviewed 2026-09-04. Remediated 2026-09-05 on branch `cleanup/2026-09-05`.

This file used to be a to-do list. Most of it has been done, so it is now a
record of what was fixed and — the part worth your attention — what was
deliberately left alone.

## Verdict, revised

The original review said the security fundamentals were already right and named
three problems. The fundamentals *were* right in the places it looked: prepared
statements, `password_hash`/`password_verify`, `session_regenerate_id` on
sign-in, a role check at the top of every API endpoint.

It looked in the wrong places. The role checks answer "is this a teacher?" but
nothing anywhere answered "is this *their* class", and the attendance handlers
took the shape of the form on trust. Those were the two real holes, and neither
was in the original list.

The other thing the first pass missed is that several features had never worked
at all: adding a teacher, the attendance report, and the redirect to the sign-in
page. Each failed in a way that produced no error a user would report — an
exception behind a JSON endpoint, a column that silently summed to zero, a 404.
A codebase that is never exercised end-to-end accumulates these quietly.

## Fixed

The full list with reasoning is in the last section of `README.md`, which is the
better place for it: it belongs with the project, not in a review file. In
summary:

| | |
| --- | --- |
| Authorisation | A teacher may now only record, correct or print a register for a course-and-section they actually teach. Checked on GET and again on POST. |
| Submitted data | Marks are matched against the class roster and against `P`/`A`; everything else is rejected rather than inserted. |
| Accounts | Random temporary passwords, a login throttle, one generic sign-in error, password rules applied to admin resets, 404 rather than success when the account does not exist. |
| Identifiers | Teacher IDs are allocated numerically from the right table. Adding a teacher works. |
| Sessions | HttpOnly, SameSite, conditional Secure, an absolute lifetime, JSON 401 on API paths, and a logout that actually clears the cookie. |
| Redirects | Computed from the file's own location, never from the Host header; stored targets checked to be on this site. |
| Output | Escaped in HTML and, separately, for embedding in `<script>`. |
| Reporting | The attendance report queries columns that exist and counts the mark the table actually stores. |
| Schema | The `attendance` table is defined with the others, with a uniqueness constraint the application could not enforce alone. |
| Failure modes | A database outage shows the status page rather than a blank one; unparseable dates are refused rather than turned into 1970. |

70-odd tests in `tests/`, no dependencies, `php tests/run.php`.

## Deliberately not done

**Students sign in with no password.** Any student ID gets you that student's
record, and the IDs are sequential. This is not an oversight in the code — the
`students` table has no password column — so fixing it means a schema change, a
way to issue a first password, and a screen to change it. That is a product
decision and a new page. It is called out in `README.md`, in `index.php` at the
point where it happens, and here.

**A forced password change for teachers.** The right fix for the accounts that
still have their ID as their password. Needs a `password_reset_required` column
and a change-password page.

**CSRF tokens on the admin JSON API.** The endpoints under `admin/api/` are
authenticated by session cookie and have no token. The session cookie is now
`SameSite=Lax`, which stops a cross-site POST from carrying it, so the practical
hole is closed; a token is the belt to that braces and needs a change to
`admin/dashboard.js` to send it. Worth doing.

**An audit trail for attendance edits.** `modified_dates` records *when* a row
was corrected but not by whom or from what. Answering a dispute needs both. This
is a schema change.

**Rewriting the git history.** A live database password is readable in every
commit before 2026-09-05. Rewriting is irreversible and affects every clone, so
it was left to you — see `SECRETS-TODO.md`.

**`date_default_timezone_set` in `Session::init()`.** The original review is
right that a global setting configured as a side effect of session handling is
surprising. Moving it needs a bootstrap file that every entry point includes,
which is a restructuring worth doing on its own rather than folded into a
security pass.

**A `LICENSE`.** Yours to choose.

## Notes for a future session

The rules that can be stated without a database live in `utils/` as classes with
pure functions, and every one of them is tested. When you add behaviour, put the
decision there and the plumbing in the page — that is what made the attendance
handlers testable, and it is why the correction-history overflow was found.

`tests/RequiresTest.php` walks every PHP file and checks each `require` names a
file that exists with exactly that spelling. Keep it: this project is written on
a case-insensitive filesystem and deployed on a case-sensitive one, and a failed
`require` is a blank page in production.

The weakest remaining area is still account lifecycle. Everything in
"Deliberately not done" that matters is there.

## Licence, 2026-10-02

The author chose one licence for all of their projects: free for personal,
non-commercial use, modifiable for the user's own use, and not to be
distributed, original or modified. No standard licence says that, so `LICENSE`
is a short custom text, the same in every project apart from the year and what
it excludes. The README's licence section says the same. Anything above that
calls the licence an open question, or calls the project MIT, is superseded.

## CI, 2026-10-02

`.github/workflows/ci.yml` runs `tests/run.php` on PHP 8.4, on
`ubuntu-latest`. No MySQL and no credentials. Nothing has been pushed, so it
has not run on GitHub yet. Every job was run before committing, from a fresh
clone of this branch, the way a runner would run it: Linux jobs in a throwaway
Ubuntu 24.04 (the image `ubuntu-latest` uses) with the same tool versions. 74
tests, 660 assertions.

## The author's update, 2026-12-09

Merge only, not a pass. This project had only `main`, so `eRAS.zip` was
imported untouched on a new branch, `cleanup/2026-12-09` (`5320c2e`).
74 tests and 660 assertions before, the same after, all passing.

The author moved jQuery from a vendored file to Composer.
`composer.json` requires `components/jquery` `^4.0`, and `composer.lock`
pins 4.0.0, the same version as the deleted `assets/js/jquery.min.js`, so
the dashboard runs the same jQuery. `admin/dashboard.html` now loads
`../vendor/components/jquery/jquery.min.js`. `/vendor/` is gitignored,
`tests/RequiresTest.php` skips it, and `LICENSE` and the README say so.

**A deployed copy needs `composer install`** for the admin dashboard to
get its jQuery. Without it, the dashboard's script tag returns 404, and
`dashboard.js` throws at its first `$(...)`: at load (line 162) and
partway through its setup handler (line 31), so the search and filter
inputs never get their listeners.

The suite and CI do not need Composer: no test loads jQuery, and
`RequiresTest` only skips `vendor/`. Composer is not installed on this
machine. `vendor/` and `.ENV` were not imported. The zip's `.ENV` is
byte-identical to the one here (see `SECRETS-TODO.md`), and that file was
left untouched.

## Web pass, 2026-12-09

The web pass only (the author's decision for #26), not a full pass. On
`cleanup/2026-12-09`. Suite before: 74 tests, 660 assertions. After: 86
tests, 835 assertions, all passing. The new checks are in
`tests/WebPassTest.php`; they read the files the pages are served from, and
run `index.php` (GET) and `Status::error` in a subprocess to check the pages
as served. No database and no `.ENV` are needed.

**Signed-in pages are `noindex, nofollow`** (`f7b1c08`). The pages share no
layout (each entry point renders its own `.html` file), so the tag is in
each template: the three dashboards, the three attendance pages,
`admin/index.html` and `template/status.html`. The tests require it on every
`.html` file except `home.html`, require that no PHP file prints a document
of its own, and that only `index.php` renders `home.html`, so a new page
cannot slip past. `logout.php` only redirects and the `admin/api/`
endpoints return JSON, so they have no page to tag.

**`robots.txt`** disallows `/admin/`, `/teacher/`, `/student/`,
`/attendance/`, `/auth/`, `/template/` and `/logout.php`. Relative paths,
no `Sitemap:` line. Two things to know:

- A disallowed page is never fetched, so a crawler never sees its
  `noindex`; a signed-in URL that is linked from somewhere public could
  still appear in results as a bare address. Both rules were applied as
  the author decided (the same question was raised for Album, Blog and
  KhaataGaata). Dropping the disallows would let `noindex` remove them
  completely.
- Crawlers read `robots.txt` only at the root of a host. If eRAS is
  deployed under a sub-path, the rules have to move to the host's own
  `robots.txt`, prefixed with that path.

**The sign-in page has SEO** (`979aa66`): a meta description written from
what eRAS does, and Open Graph and Twitter `summary` tags with the same
title and description. The title is unchanged.

**Not added, because the site has no address yet** (author, 2026-12-09),
and tested to stay out until it has one. Once it is deployed, add to
`home.html` a `<link rel="canonical">` and `og:url` with the landing page's
full URL; a `sitemap.xml` listing that one URL; and a
`Sitemap: <full URL>/sitemap.xml` line in `robots.txt`. Then relax the
"nothing names an address" test to match. An `og:image` also needs an
absolute URL; the only candidate asset is `assets/img/TU-Logo.svg.png`,
which is the university's emblem rather than an image of eRAS, so whether
to use it is the author's call.

**Overscroll is off** (`ae06f0a`): `html, body { overscroll-behavior: none }`
in `assets/css/theme.css`, which every page loads except the print page
(`print.css` only) and the status page (inline styles); each of those has
the same rule. No inner scroller set `overscroll-behavior` or `contain`, so
there was nothing to keep. The test follows each page's stylesheet links.

No Pages workflow and no demo: this is a PHP server app. No npm. No
visible copy or layout change.

**For the author to check (not changed):** `admin/` holds both `index.php`
(the dashboard) and `index.html` (an old "Coming Soon" page). Which one a
request for `/admin/` gets depends on the server's `DirectoryIndex` order;
Debian's default Apache config lists `index.html` before `index.php`, which
would show the placeholder instead of the dashboard. `php -S` prefers
`index.php`. Deleting `admin/index.html` would remove the doubt, but
deleting files is your call. It is marked `noindex` either way.
