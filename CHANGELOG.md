# Changelog

All notable changes to Miaumiau are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Before 1.0.0, rules,
stored data and the interface can still change. Changes to the rules are also
listed in the change log of [Game-Rules.md](Game-Rules.md).

## [Unreleased]

### Added

- Impressum (`/impressum`) and Datenschutzerklärung (`/datenschutz`), linked
  in the footer of every page and on the registration form. The details of
  the operator come from `LEGAL_NAME`, `LEGAL_ADDRESS` and `LEGAL_EMAIL` in
  `.env.local`. Without them both pages show a red notice.
- Admins get a mail when somebody registers, with the player name and a link
  to the account in the admin area. Blocked admins get none. An account that
  an admin creates sends no such mail.
- German error pages for 403, 404 and 500 in production.
- `docs/hosting.md`: the proxy setting `SYMFONY_TRUSTED_PROXIES` for
  Uberspace, the operator details, and a checklist "Before the launch".
- Deployment to Uberspace 7 with GitHub Actions, started by hand
  (`.github/workflows/deploy.yml`). It runs all checks first, uploads a
  built release with `rsync` and switches to it in one step
  (`deploy/activate.sh`). `docs/deployment.md` describes the setup of the
  server, the secrets and a rollback, how to find the cause of an error 500
  on the live system, the pitfalls of the first deployment, and how to set up
  the mailbox for the account mails.
- GitHub Actions runs all checks on every push to `main`, with MariaDB 10.11,
  the version of the server (`.github/workflows/tests.yml`).
- `public/.htaccess` for Apache on Uberspace 7.
- Log file on the live system: Monolog writes errors, with the messages of
  the same request before them, to one file per day
  (`shared/log/prod-<date>.log` on the server). The 14 newest files stay.
  `deploy/activate.sh` links `var/log` there, so the log outlives a
  deployment.
- `deploy/mercure/`: the settings and the start script of the Mercure hub on
  Uberspace 7. The script reads the port, the key and the addresses from
  `.env.local` of the app.

### Changed

- Deleting an account also replaces the name in the log of its games with
  "Gelöschter Spieler", and removes the account from tables that wait for
  players. A table of the account closes.

## [0.3.0] - 2026-12-11

### Added

- Real-time updates with Mercure (`symfony/mercure-bundle`). DDEV runs the hub
  as the service `mercure`, and nginx forwards `/.well-known/mercure` to it.
  After the update, run `ddev restart` once. The table subscribes to its
  topics, and a cookie allows only the table and the own seat. The command
  `app:dev:publish` (dev only) shows a test notice at the newest table.
- Tables for several humans. `/tische` lists the open public tables and has
  the form to open a table: public or with an invite link only, match mode,
  start player, 10 to 30 seconds per turn. In the waiting room
  `/tisch/<token>` players join as guests or with their account. The host adds
  bots, removes seats, starts the game or closes the table. The lobby and the
  waiting room update live. The home page links to the tables.
- Live table: at a table with several humans every move, bot move and
  timeout reaches the other players at once, without a page reload. A bot
  moves only once, even when every browser at the table asks for the move.
- At the end of a match: "Noch eine Partie" starts the next match with the
  same settings. Against bots it starts at once. At a table for several
  humans it opens a new waiting room with the same bots, and the other
  players see "Zur neuen Partie". "Andere Einstellungen" (games against bots)
  leads to the form, and "Zur Lobby" to the tables.
- At a table of several humans, when a player leaves after the end of the
  match (to the lobby or to the table of the next match), the other players
  get a short notice, and the result box shows it.
- When another player or a bot calls "Miau", a short notice shows the call
  at the table and hides after 2 seconds.
- The lobby lists the registered players with a dot for the online status:
  green for available, orange for in a game, red for offline. Only logged-in
  players see the list. Guests see how many registered players are online.
  Every open page of a logged-in player sends a sign of life every 25
  seconds. After 60 seconds without one, or at once when the page closes or
  the player logs out, the player is offline. In the profile,
  "Online-Status" turns the entry off.
- Lost connection (`ONLINE-03`): at a table with several humans, a player
  whose page is no longer connected to the Mercure hub keeps the seat for 60
  seconds. The others see "Verbindung weg" with the seconds left. A player who
  is not back in time is out, and the others play on. The hub needs the
  directive `subscriptions` (DDEV: run `ddev restart` once; Uberspace: see
  `docs/hosting.md`).
- `docs/hosting.md`: requirements of the live system, setup on Uberspace with
  the Mercure hub, and the changes for a webspace without long-running
  processes (polling instead of Mercure).

### Changed

- The server sets the time of a bot move (3 to 5 seconds after the last
  move) and refuses an earlier request. All browsers at the table ask at the
  same time. The browsers correct their clock by the time of the server, so a
  wrong clock no longer moves the deadlines, and a tab that comes back from
  the background asks for an overdue step at once.
- DDEV runs PHP 8.5 instead of 8.6, the highest version on Uberspace. Run
  `ddev restart` once.
- Rules `ONLINE-01` and `ONLINE-03` for tables with two or more humans: the
  turn time limit is required and at most 30 seconds, and a player who loses
  the connection has a grace period of 60 seconds before the player is out.
  A single human against bots is never out. The rules page explains both.
  `MatchSettings` has the limits for the multiplayer tables of 0.3.0.

## [0.2.0] - 2026-12-10

### Security

- All forms send a CSRF token. The server rejects a new game or a move
  without a valid token with status 403. This uses `symfony/security-bundle`.

### Added

- Accounts: registration with email address, unique player name and password.
  A mail with a link confirms the email address. The link is valid for 24
  hours. Login works only after the confirmation.
- Login and logout, with "Angemeldet bleiben" for 30 days. After 5 failed
  attempts per minute, the login is blocked for a while.
- New mail with a confirmation link on request, at most 3 mails per hour for
  an address. The answer is the same for every address.
- Two groups: players and admins. The command `app:user:role` makes the
  first admin. After that, admins give and take the role in the admin area.
- Login log with time, result, anonymized IP address and browser of every
  login and failed attempt. The command `app:login-log:prune` deletes entries
  older than 90 days.
- The interface and the validation messages use German as default locale.
- "Passwort vergessen": a mail with a link to set a new password. The link
  is valid for 1 hour and only once. The answer is the same for every
  address, and an address gets at most 3 mails per hour. Setting a new
  password also confirms the email address.
- Profile page `/profil`: a player can change the player name, the email
  address and the password. Running games show the new player name. A new
  email address counts only after the confirmation link in a mail to that
  address. That address gets at most 3 mails per hour. A new password needs
  the current password.
- Avatars: every account gets a random cat. On the profile page the player
  can choose fur, pattern, eyes and accessory, with a live preview. Bots get a
  fixed cat, guests a grey symbol. Avatars show at the table and next to the
  player name at the top.
- A player can upload an own image (JPG, PNG or WebP, at most 2 MB) when an
  admin allows it. The image is cropped to a square of 256 × 256 pixels and
  stored without EXIF data. The player can go back to the cat.
- A player can delete the account on the profile page, with the password
  and a confirmation. The games stay, and the seat shows "Gelöschter
  Spieler". The login log and an uploaded image are deleted. Nobody can use
  "Gelöschter Spieler" as a name.
- Admin area `/admin`, only for admins, with a link in the header:
  - user list with avatar, name, email address, group, confirmation,
    registration, last login and number of games, with a search for name or
    email address;
  - detail page with the account data, statistics (played, won, win rate,
    average penalty points), the last 100 games with mode, co-players,
    status, winner and own penalty points, and the last 50 logins;
  - an admin can allow or forbid the upload of an own image and delete an
    uploaded image;
  - an admin can create an account. The player gets an invitation mail with
    a link to set the password, valid for 7 days;
  - an admin can block and unblock an account. A blocked account cannot log
    in, and an open session ends with the next click;
  - an admin can give and take the admin role and mark an email address as
    confirmed. An admin cannot block the own account or take the own role.
- Skill `miaumiau-dev` for developers: the workflow for a change and a
  release, known pitfalls, and scripts. `check.sh` runs all checks in one
  go, `test-user.sh` makes and deletes test accounts (command
  `app:dev:test-user`, dev only), `mail-link.sh` prints the link of the
  newest mail in Mailpit, `urls.sh` the local addresses.
- Rules page `/spielregeln` for everybody, with or without an account: the
  rules in plain German with examples, a table of contents and an overview of
  the special cards. The header links to it on every page. At the table the
  link opens a new tab.
- Every password field has a button with an eye symbol that shows or hides
  the password, so a player can check a long password before sending it.
- A logged-in player plays with the player name of the account and can open
  the game in any browser after logging in.
- Guests are marked with "(Gast)" at the table. A guest cannot use a name that
  belongs to an account, without regard to case.
- When a guest logs in, the account takes over the games of the guest session,
  and the seat gets the player name of the account.
- Table `game_participant`: one row per seat with the account, the penalty
  points and the result at the end of the match, for the game list and the
  statistics. Games from before this change have no rows.
- Project section in `AGENTS.md`: DDEV commands, languages, rule book, stored
  games, test and browser notes, workflow.

### Changed

- Commit messages have no `Co-Authored-By` line. `AGENTS.md` says so, and the
  history on GitHub was rewritten without it.

### Fixed

- On small screens the header links wrap to a second line, and wide tables
  scroll inside their box instead of widening the page.
- `docs/development.md` explains that a new property of a stored class is
  uninitialized in old games. A default value of the constructor does not help.

## [0.1.0] - 2026-12-10

First version: a guest plays against bots in the browser.

### Added

- `README.md`, `docs/architecture.md`, `docs/development.md` and this change log.
- Match mode "fixed number of rounds" (`round_count`, 1 to 50 rounds, default 5).
  After the last round the player with the fewest penalty points wins. A tie
  leads to a tiebreak round (MATCH-01, MATCH-03). (`fa3b357`)
- The game log shows the action number within the round, newest first, and the
  elapsed round time per entry. The table shows a running round clock. The
  result dialog shows the duration and the number of actions of the round.
  (`bf01cd6`)
- The new game form has a name field per bot. The session remembers the
  nickname, the bot count and the bot names. (`9890407`)
- At the end of a round all hands are revealed, at the seats and in the result
  dialog. (`230d8db`)
- A bot on turn shows a pulsing thought bubble and moves after a random pause
  of 3 to 5 seconds. (`230d8db`)
- Playable game against 1 to 5 bots in the browser: new game form, table with
  Turbo and Stimulus, jack wish, calls, turn timer, result dialog, game log.
  The match is stored in the `game` table. (`485909d`)
- Rules JACK-05 (jack as start card), END-03, MATCH-02 and MATCH-03 (tiebreak
  round). (`485909d`)
- Symfony project with the rule engine in `src/Game/`. `Game-Rules.md` gives
  every rule an ID, and `RuleCoverageTest` fails when a rule has no test.
  (`8557277`)

### Changed

- The calls are named "Miau" and "Miau Miau" in the interface. The rule IDs
  CALL-01 and CALL-02 stay the same. (`4d17473`)
- New game defaults: 2 bots and no turn time limit. (`9890407`)
- Time per turn: 10 to 60 seconds or off, instead of at most 10 seconds
  (ONLINE-01). (`03a6836`)

### Fixed

- A jack that ends the round no longer logs a suit wish. (`230d8db`)
