# Development

## Environment

The project runs in DDEV: PHP 8.5, nginx, MariaDB 11.8. PHP 8.5 is the
highest version of the live system (Uberspace, see [hosting.md](hosting.md)):
do not raise it in `.ddev/config.yaml` before the live system offers it. Run console commands
inside the container with `ddev exec`:

```bash
ddev exec php bin/console debug:router
```

- `.env` holds the defaults and is committed. `DATABASE_URL` points to the DDEV
  database.
- Local secrets go in `.env.local`, which git ignores.
- The test environment uses the database `db_test`. The `post-start` hook in
  `.ddev/config.yaml` creates it.
- The Mercure hub runs in the DDEV service `mercure`
  (`.ddev/docker-compose.mercure.yaml`, image `dunglas/mercure:v1`). nginx
  forwards `/.well-known/mercure` to it (`.ddev/nginx/mercure.conf`). The
  development keys in that file are the same as in `.env`. Show a test notice
  at a table, in every browser that has the table open:

  ```bash
  ddev exec php bin/console app:dev:publish "Hallo"
  ```

  The notice goes to the newest game. `--game=<id>` chooses another game,
  `--seat=<player id>` sends the notice only to one seat. The hub log shows
  subscribers and rejected tokens: `docker logs ddev-miaumiau-game-mercure`.
  The hub has the directive `subscriptions`: the app asks it which players
  are connected (`ONLINE-03`). After a change of the hub settings, run
  `ddev restart`.

After a schema change, migrate both databases:

```bash
ddev exec php bin/console doctrine:migrations:migrate --no-interaction
```

```bash
ddev exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
```

## Accounts

- Mails go to Mailpit. `ddev mailpit` opens it.
- Make the first admin with the command below. After that, admins give the
  role in `/admin`.
- Make a user an admin:

  ```bash
  ddev exec php bin/console app:user:role anna@example.com admin
  ```

- Delete old login log entries. A cron job should run this daily in
  production:

  ```bash
  ddev exec php bin/console app:login-log:prune
  ```

- Make a confirmed test account for a browser check, and delete it with its
  games afterwards. The command exists only in the dev environment. The
  password goes to `var/test-user.txt`:

  ```bash
  .claude/skills/miaumiau-dev/scripts/test-user.sh create test@example.com --admin
  ```

  ```bash
  .claude/skills/miaumiau-dev/scripts/test-user.sh delete test@example.com
  ```

- `.claude/skills/miaumiau-dev/scripts/mail-link.sh` prints the link of the
  newest mail in Mailpit, and `urls.sh` the local addresses for a browser.
- `MAILER_SENDER` in `.env` is the sender of the account mails.
- Uploaded avatar images go to `public/uploads/avatars/`, which git ignores.
  In production this directory must be writable by PHP and must survive a
  deployment. Tests use `var/test/avatars/`.
- Admins allow the image upload for a player on the detail page of the
  player in `/admin`.

## Checks

Run all checks before a commit:

```bash
.claude/skills/miaumiau-dev/scripts/check.sh
```

The script syncs the files, runs the migrations of both databases, validates
the schema, runs `lint:container`, `lint:twig`, `lint:yaml` and PHPUnit, and
shows the output only for a failed check. `check.sh <filter>` runs only the
tests that match the filter.

The skill `.claude/skills/miaumiau-dev/SKILL.md` describes the whole
workflow for a change and a release, with known pitfalls.

`ddev exec php bin/phpunit --testdox` lists the tests by rule ID.

## Conventions

[AGENTS.md](../AGENTS.md) has the full list. The most important points:

- Code, comments, commit messages and these docs are in English. The game
  interface and the rule book are in German.
- Use plain, factual sentences and no em-dashes.
- Fix a bug with a test that reproduces it first.
- Prefer attributes (`#[Route]`, `#[MapRequestPayload]` ...) to configuration
  files.

## Add a rule

1. Write the rule in [Game-Rules.md](../Game-Rules.md) with the next free ID,
   as section 13 of the rule book describes. Add a line to its change log.
2. Write a test in `tests/Game/` whose `#[TestDox]` starts with the rule ID.
   `RuleCoverageTest` fails until this test exists.
3. Implement the rule:
   - a play that is forbidden: a `PlayRestriction` in `src/Game/Rule/Restriction/`;
   - the effect of a card: a `CardEffect` in `src/Game/Rule/Effect/`;
   - a multiplier at the end of a round: a `FinishMultiplier` in
     `src/Game/Rule/Scoring/`;
   - anything about turn order, drawing, calls or the end of a round: `Round`.

   Add a new rule class to `RuleBook::standard()`.
4. If a log line is needed, add a `RoundEvent` type and describe it in
   `src/Table/EventDescriber.php`.
5. Explain the rule for players on the rules page
   (`templates/rules/index.html.twig`), in plain German, and add the rule ID
   to the `data-rules` attribute of its section. `RulesPageTest` fails until
   every rule of the rule book is on the page.
6. Add an entry to [CHANGELOG.md](../CHANGELOG.md).

## Add a setting

1. Add the `cfg.*` value to the settings table of the rule book.
2. Add a property with a default value to `MatchSettings` and validate it in
   the constructor.
3. Add the field to `NewGameRequest`, with validation constraints, and pass it
   to `settings()`.
4. Add the field to `templates/home/index.html.twig`.

Games are stored as serialized objects. In a game stored before the change,
the new property of `MatchSettings` is uninitialized: the default value of a
constructor parameter does not apply on unserialize, and reading the property
throws an `Error`. Handle the missing value, or only read the property where
old games cannot reach it. `roundCount`, for example, is only read in the mode
`round_count`, which old games cannot have.

## Change log

[CHANGELOG.md](../CHANGELOG.md) follows the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format:

- Every change that a player or a developer notices gets an entry under
  `Unreleased`, in the same commit as the change.
- Use the groups `Added`, `Changed`, `Fixed` and `Removed`.
- When a version is released, the entries under `Unreleased` move to a new
  section `## [x.y.z] - YYYY-MM-DD`, and the release commit gets the git tag
  `vx.y.z`. The project uses [Semantic Versioning](https://semver.org/).
  Before 1.0.0, a new feature raises the minor version (0.2.0) and a fix
  raises the patch version (0.1.1).

## Debugging

- `var/log/dev.log` and the profiler at `/_profiler` show the last requests.
- The in-app browser of the Claude desktop app blocks assets on `*.ddev.site`.
  Use the HTTP port of the web container instead. `ddev describe` shows it.
