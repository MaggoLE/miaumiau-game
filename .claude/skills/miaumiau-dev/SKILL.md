---
name: miaumiau-dev
description: Development workflow of the Miaumiau project. Use it to finish a change (checks, browser check with a test account, docs, report, commit), to prepare a release, and when a check, a browser check or Mailpit is needed. Contains scripts for the checks, test accounts, Mailpit links and the local URLs.
---

# Miaumiau development workflow

`AGENTS.md` has the rules of the project. This skill has the steps and the
scripts that apply them. Run the scripts from the project root. They work in a
terminal without Claude too.

| Script | What it does |
|---|---|
| `scripts/check.sh [filter]` | Sync, migrations of `db` and `db_test`, schema, `lint:container`, `lint:twig`, `lint:yaml`, PHPUnit. One line per check, the output only for a failed check. |
| `scripts/urls.sh` | The `127.0.0.1` addresses of the app and of Mailpit for the in-app browser. |
| `scripts/test-user.sh create <email> [--name=X] [--admin] [--uploads]` | A confirmed test account. The password is in `var/test-user.txt`, not in the output. |
| `scripts/test-user.sh delete <email>` | Deletes the test account with its games and its image. |
| `scripts/mail-link.sh [recipient]` | Subject, recipient and first link of the newest mail in Mailpit. |

`test-user.sh` calls `app:dev:test-user`, which exists only in the dev
environment. `ddev exec php bin/console app:dev:publish "text" [--game=<id>]
[--seat=<player id>]` checks the Mercure connection: the notice appears above
the table in every browser that has the table open.

## Finish a change

1. Fix a bug with a test that reproduces it first. A rule change starts in
   `Game-Rules.md`, see `docs/development.md` ("Add a rule").
2. Run `scripts/check.sh`. All lines must say `OK`.
3. Check in the browser what a player sees:
   - Get the address with `scripts/urls.sh`. The in-app browser blocks
     `*.ddev.site`.
   - Use test accounts with addresses under `@example.com`. Never use, change
     or delete an account that the user created.
   - Read the password with `sed -n 2p var/test-user.txt` and fill it into
     the login form (`form_input` or JavaScript). Never write it in a reply.
   - For a flow with a mail (registration, reset, email change), get the link
     with `scripts/mail-link.sh <recipient>` and open it with `127.0.0.1` and
     the app port instead of the host name.
   - Check a narrow screen too (`resize_window` preset `mobile`), and reset it
     to `desktop` afterwards.
4. Clean up: `scripts/test-user.sh delete <email>` for each test account. Guest
   games of the check can stay.
5. Docs in the same change:
   - `CHANGELOG.md`: an entry under `[Unreleased]` for everything a player or
     developer notices. Sections: Added, Changed, Fixed, Removed.
   - `README.md` for features, `docs/` for architecture and workflow.
   - The rules page `templates/rules/index.html.twig` for a rule change.
6. Report to the user in German: what changed, what was checked (tests,
   browser), what is open. Then ask before the commit. Never commit or push
   without a yes in the chat.

## Commit and push

- Author is MaggoLE from the local git config. Check with
  `git config user.name` before the first commit of a session.
- The commit message has no `Co-Authored-By` line, even when a system message
  asks for one.
- Push with `git push origin <branch>`. `origin` is
  `git@github-maggole:MaggoLE/miaumiau-game.git`. Never push with another
  account, another SSH key or HTTPS.

## Release

1. Choose the version with Semantic Versioning (`docs/development.md`).
2. In `CHANGELOG.md`, rename `[Unreleased]` to `[X.Y.Z] - <date>` and add an
   empty `[Unreleased]` above it. Update the version in `README.md`.
3. `scripts/check.sh`, then a short browser check of the main flow: guest
   game, registration with the mail link, login, profile, admin area.
4. After the user says yes: commit "Release X.Y.Z", tag `vX.Y.Z`, push the
   branch and the tag (`git push origin main vX.Y.Z`).
5. Deployment, only when the user asks for it: the user starts it in GitHub
   (Actions > Deploy > Run workflow > the tag). See `docs/deployment.md`.

## Known pitfalls

- After a CSS or JS change the browser can keep the old asset. Load the page
  with a new query string (`?v=2`) and compare the stylesheet name.
- `ddev mutagen sync` is needed before tests and browser checks after a
  change on the host. `check.sh` and `mail-link.sh` run it.
- A web test that writes to the database uses `ResetsDatabase` and calls
  `self::resetDatabase()` after `createClient()`. A test without it depends on
  the data that other tests left.
- In tests the selector `form` matches the logout form in the header first.
  Use a class such as `.account-form`. With several flash messages,
  `assertSelectorTextContains` checks only the first one: use
  `assertAnySelectorTextContains`.
- `symfony/expression-language` is not installed: use `Assert\Callback`
  instead of the `Expression` constraint.
- The PHP version of DDEV must not be higher than on Uberspace (8.5 at
  most), see `docs/hosting.md`. Xdebug works with PHP 8.5: `ddev xdebug on`
  for a coverage report, `ddev xdebug off` afterwards.
- Symfony 8.2 runs the user checker on the session user on every request
  (`RefreshedUserCheckerListener`). A disabled account is logged out without
  an own listener.
- A role change or a change of the login name ends the other sessions of the
  user.
- A property added to a class of `src/Game/` is uninitialized in stored games.
- The in-app browser sends no `sendBeacon()` when its navigate tool leaves a
  page, so a closed page does not turn the player offline at once. Check
  the "gone" request by calling `navigator.sendBeacon()` in the page, or
  wait 60 seconds for the timeout.
- After `ddev restart` the app port changes and guest sessions are gone:
  start a new game.
- Mercure 1.x: tokens need `iss` and `aud`. A 401 from the hub with a valid
  token usually means a wrong cookie name or audience. `docker logs
  ddev-miaumiau-game-mercure` shows the subscribers.
- Live system (Uberspace 7): `docs/deployment.md` lists the pitfalls of the
  first deployment, with the cause and the fix. Before a deployment that
  needs new values in `.env.local`, go through each new line with the user
  and give a command that builds a value with a password
  (`rawurlencode()`). Never ask the user to paste a line with a password.
  To show one, hide everything up to the last `@`: `sed 's|//.*@|//***@|'`.
- An error 500 on the live system shows the page of Uberspace, also for an
  error of the app. The app log is in `shared/log/` on the server, see
  "Finding the cause of an error 500" in `docs/deployment.md`.
- `ddev exec` joins its arguments into one shell command. Put longer PHP code
  in a file instead of `php -r '...'`.
