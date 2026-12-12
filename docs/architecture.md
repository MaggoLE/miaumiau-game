# Architecture

This document describes the code as of 2026-12-10: a guest plays against bots
in the browser. The rules themselves are in [Game-Rules.md](../Game-Rules.md).

## Overview

The code has four layers. Each layer only uses the layers below it.

| Layer | Folder | Depends on Symfony |
|-------|--------|--------------------|
| Browser | `templates/`, `assets/` | Twig, Stimulus, Turbo |
| Web | `src/Controller/` | yes |
| Table (application services) | `src/Table/`, `src/Entity/`, `src/Repository/` | yes |
| Rule engine | `src/Game/` | no |

`config/services.yaml` excludes `src/Game/` from the service container. The
engine classes are plain objects that the table layer creates.

## Rule engine (`src/Game/`)

The engine knows the cards, the rules and the course of a round and a match.
It has no database, no clock and no HTTP. Tests in `tests/Game/` use it
directly.

### Cards (`Card/`)

- `Suit` and `Rank` are enums with German labels. `Rank::penaltyPoints()` gives
  the penalty points (SCORE-01), `Rank::strength()` the order for sorting.
- `Card` is a value object. Its code is suit plus rank, for example `H7`,
  `C10` or `DJ`. Tests and the web layer use these codes.
- `Deck` creates the two decks of 32 cards (SETUP-01).

### Round (`Round/`)

`Round` runs one round on a mutable `RoundState`:

- `Round::deal()` shuffles, deals and turns the start card.
- `check()` and `legalPlays()` tell whether a `Play` is allowed.
- `play()`, `draw()`, `timeout()`, `leave()` and `wishStartSuit()` change the
  state. A forbidden move throws `IllegalMove`, which carries the rule ID.
- `releaseEvents()` returns the `RoundEvent`s since the last call. The table
  layer turns them into log lines.
- When the round ends, `result()` returns a `RoundResult` with the winner, the
  multiplier and the penalty points per player.

`RoundState` holds the players and their hands, the draw and discard piles,
the current player, the direction, the open draw chain, the suit wish, the
pending skips and the result.

### Rules (`Rule/`)

`RuleBook` collects three kinds of rules. `RuleBook::standard()` lists the
rules that are in play.

| Interface | Purpose | Folder |
|-----------|---------|--------|
| `PlayRestriction` | Forbids certain plays. A play is legal when no restriction returns a reason. | `Rule/Restriction/` |
| `CardEffect` | Writes the effect of a played card into a `TurnOutcome` (draw chain, direction, skip, wish). | `Rule/Effect/` |
| `FinishMultiplier` | Multiplies the penalty points, depending on the play that ended the round. | `Rule/Scoring/` |

Every rule class returns its rule ID from `ruleId()`. Rules that are part of
the flow (turn order, drawing, calls, end of round) are in `Round` itself.

### Match (`GameMatch/`)

`GameMatch` plays rounds one after another ("Match" is a reserved word in PHP):

- It keeps the penalty point totals, the results and the eliminated players.
- `MatchSettings` holds the `cfg.*` values of the rule book: start player,
  match mode, score limit, round count and time per turn.
- `MatchMode` is `single_round`, `score_limit` or `round_count`.
- When a match ends in a tie, `tiebreakPlayers()` returns the tied players, and
  the next round is a tiebreak round (MATCH-03).

### Bots (`Bot/`)

`SimpleBot::decide()` returns a `BotMove`: a start wish, a play or a draw. The
bot extends draw chains, prefers cards with high penalty points and keeps its
jacks unless a jack ends the round. It wishes its most frequent suit and always
makes the right call.

## Table layer (`src/Table/`, `src/Entity/`)

### Persistence

The `Game` entity stores one match:

- `seats`: JSON list of `{id, name, bot}` in seating order. The human player
  has an ID like `p-1a2b3c4d5e6f`, bots have `bot-1`, `bot-2` and so on.
- `matchData`: the `GameMatch` object, serialized and base64 encoded. The
  randomizer is part of it, so it uses the engine `Xoshiro256StarStar`, which
  can be serialized.
- `turnDeadline`: end of the current human turn, or null when there is no time
  limit or a bot is on turn.
- `botMoveAt`: when the bot on turn moves, 3 to 5 whole seconds after the
  last move (the column stores no fractions). Null when a human is on turn,
  and in games from before: then the bot moves at once.
- `log`: the last 40 log entries, each with `number`, `text` and `seconds`.
  The entry of a right "Miau" call (`CALL-01`) also has `miau` with the
  player ID and an entry ID. `toasts_controller.js` shows such a call of
  another player for 2 seconds, once per tab: the tab keeps the shown IDs in
  `sessionStorage`. On the first visit of a game, older calls are not shown.
- `roundStartedAt`, `roundEndedAt`, `roundActions`: time and action count of
  the current round.
- `absences`: seats of humans without a connection, with the time when the
  missing connection was found (`ONLINE-03`). Null when all are connected.
- `departures`: the players who left a table of several humans after the end
  of the match, with `to` (`lobby` or `next` for the table of the next match)
  and an ID. Null in games without departures.
- `version`: optimistic locking. Two requests that change the same game at the
  same time cannot both win.

The `GameTable` entity is a table for several humans before the game starts:

- `token`: the address of the table, `/tisch/<token>`. It is random, so only
  people with the invite link, or people who find a public table in the
  lobby, can join.
- `status`: `waiting`, `started` or `closed`. The table closes when the host
  leaves before the start.
- `seats`: JSON list of `{id, name, bot, userId}`. The first seat is the host.
  At the start the seats become the seats of the `Game`, with the same IDs.
- `settings`: the `cfg.*` values of the match.
- `game`: the game after the start.
- `next`: the table of the next match. At the end of a match, the first
  player who clicks "Noch eine Partie" opens it, with the same settings and
  bots, and becomes its host. The other players then see "Zur neuen Partie"
  and join it with one click.
- `version`: optimistic locking, as in `Game`.

The lobby lists public waiting tables that changed in the last hour.

Migrations are in `src/Migrations/`.

### Services

- `GameManager` creates games and runs every move:
  - `play()`, `draw()` and `wishStartSuit()` are moves of the human player. A
    move that arrives more than 2 seconds after the deadline becomes a timeout
    and throws `TimeIsUp`.
  - `advance()` does one step without a click: one bot move, or the timeout of
    a human player whose time is up. A bot moves not before `botMoveAt`, minus
    half a second for the difference between the clocks.
  - `finishMove()` writes the log, completes a finished round and sets the
    next deadline.
- `EventDescriber` turns a `RoundEvent` into a German log line.
- `TableView` builds the array that the table template shows, from the point
  of view of one player. The other players' hands stay hidden until the round
  ends.
- `Request\NewGameRequest` maps and validates the new game form.
- `TableManager` opens a `GameTable`, seats players and bots, and starts the
  game with `GameManager::createGame()`. Only the host adds or removes seats
  and starts. A refused action throws `TableRefused` with a German message.
  `ONLINE-01` is checked again at the start.
- `Request\NewTableRequest` maps and validates the form to open a table. It
  allows 10 to 30 seconds per turn and has no "off" (`ONLINE-01`).
- `LiveUpdates` publishes a Turbo Stream `refresh` to the topic of a waiting
  table and, for a public table, to the lobby. Each browser then loads the
  page again and gets the view of its own seat. A failed publication is logged
  and does not undo the action.

The clock comes from `Psr\Clock\ClockInterface`, so tests can control the time.

## Web layer (`src/Controller/`)

| Route | Method | Action |
|-------|--------|--------|
| `/` | GET | New game form |
| `/spiel` | POST | Create a game, redirect to the table |
| `/spiel/{id}` | GET | Show the table |
| `/spiel/{id}/legen` | POST | Play cards. `play` is `H7`, `H7 H7` or `CJ\|H` (jack with wished suit), `call` is `none`, `mau` or `maumau`. |
| `/spiel/{id}/ziehen` | POST | Draw |
| `/spiel/{id}/wunsch` | POST | Wish a suit for a jack as start card (JACK-05) |
| `/spiel/{id}/weiter` | POST | Advance: bot move or timeout |
| `/spiel/{id}/naechste-runde` | POST | Start the next round |

Every POST redirects to the table with status 303. Errors such as an illegal
move appear as a flash message.

Every form sends a CSRF token in the field `_token`: `new-game` for the new
game form, `table` for all forms of the table. `#[IsCsrfTokenValid]` on the
controllers checks it. A request without a valid token gets status 403.

### Accounts

- `User` (table `user`): email address (unique, lower case), player name
  (unique without regard to case, through `playerNameCanonical`), password
  hash, roles, confirmed or not, time of the last login.
- Groups: `ROLE_USER` for every player, `ROLE_ADMIN` for admins. The
  role hierarchy gives admins `ROLE_USER` too. Only the command
  `app:user:role <email> admin|player` changes the group.
- `LoginEvent` (table `login_event`): one entry per login or failed attempt of
  an existing user, with an anonymized IP address. `App\Security\LoginRecorder`
  writes it and sets the time of the last login. `app:login-log:prune` deletes
  entries older than 90 days (option `--days`).
- `App\Security\UserChecker` refuses the login of an unconfirmed user. It runs
  after the password check, so the message does not reveal registered
  addresses.
- `App\Account\AccountMailer` sends the confirmation mail. The link is signed
  with `UriSigner`, expires after 24 hours and contains a hash of the email
  address, so it does not work after a change of the address.
- After a registration, `AccountMailer::sendRegistrationNotice()` sends one
  mail to each active admin (confirmed and not blocked). It has the player
  name and a link to the account in the admin area, not the email address. A
  failed notice goes to the log and does not break the registration.
- The password reset link is signed the same way, expires after 1 hour and
  contains a hash of the current password hash. A new password makes the link
  useless, so it works only once. A new password also ends the "Angemeldet
  bleiben" cookies, because their signature includes the password hash.

| Route | Method | Action |
|-------|--------|--------|
| `/registrieren` | GET, POST | Registration form |
| `/registrieren/mail-verschickt` | GET | "Check your mailbox" |
| `/konto/bestaetigen` | GET | Signed link from the mail |
| `/konto/bestaetigung-anfordern` | GET, POST | New confirmation mail, at most 3 per hour and address |
| `/passwort-vergessen` | GET, POST | Request a password reset link, at most 3 per hour and address |
| `/passwort-vergessen/mail-verschickt` | GET | "Check your mailbox" |
| `/passwort-neu` | GET, POST | Signed link from the mail: set a new password |
| `/profil` | GET, POST | Profile: avatar, image upload, player name, email address, password |
| `/profil/loeschen` | GET, POST | Delete the account, with password and confirmation |
| `/profil/baukasten` | POST | Delete the uploaded image and use the cat again |
| `/profil/email-abbrechen` | POST | Cancel a change of the email address |
| `/konto/email-bestaetigen` | GET | Signed link from the mail: confirm a new email address |
| `/anmelden` | GET, POST | Login, handled by `form_login` |
| `/abmelden` | POST | Logout, with CSRF token |

### Profile and avatars

- `ProfileController` shows one form per topic on `/profil`. A request handles
  only the submitted form. An invalid form gives status 422.
- A new player name shows at the seats of the running games of the account
  (`GameRepository::findRunningOf()`, `Game::renameSeatOfUser()`). Lines in
  the game log keep the old name.
- A new email address goes to `User::pendingEmail`, and a signed link
  (24 hours) goes to the new address. The old address stays the login name
  until the link is opened. A session in the browser that opens the link
  stays. Other sessions of the account end, because the login name changed.
- A new password needs the current password (`UserPassword` constraint). The
  player stays logged in. Other sessions and the "Angemeldet bleiben" cookies
  end.
- `App\Account\Avatar` holds the options of the cat builder: fur, pattern,
  eyes and accessory. `User::avatar` stores them as JSON. A new account gets a
  random cat. A bot gets a cat from its name (`Avatar::fromSeed()`), so the
  cat of a bot is always the same. A guest gets a grey symbol.
- `templates/avatar/_cat.svg.twig` draws the cat. Colors are CSS variables,
  and the pattern and the accessory are data attributes of the SVG. The
  Stimulus controller `avatar_builder` changes them for the live preview.
- `App\Account\AvatarView` decides what to show and gives Twig the function
  `user_avatar()`. `templates/avatar/_avatar.html.twig` renders it.
- An image upload is possible only when `User::avatarUploadAllowed` is set.
  Admins will set it in the admin area. `App\Account\AvatarImageStorage`
  decodes the image (JPG, PNG or WebP, at most 2 MB), crops it to a square,
  scales it to 256 × 256 pixels and stores a new WebP file in
  `public/uploads/avatars/` (parameter `app.avatar_dir`) with a random name.
  Drawing the image again drops EXIF data. Without the permission, an uploaded
  image is not shown.

### Deleting an account

- `App\Account\AccountDeleter` deletes the user. The database deletes the
  login log (`ON DELETE CASCADE`) and sets `game_participant.user` to `NULL`.
- The games stay. `Game::removeUser()` gives the seat of the account the name
  `User::DELETED_PLAYER_NAME` ("Gelöschter Spieler"), removes `userId` and
  sets `deleted`. A deleted seat is not a guest seat, so the table shows no
  "(Gast)". The `GameParticipant` row gets the same name. The log of the
  game keeps names as text, so `removeUser()` replaces the old name there as
  a whole word: "Annabell" stays when "Anna" goes. A name that is also a word
  of the log, such as "Dame", is replaced in the card names too.
- The account leaves every waiting room (`GameTableRepository::findWaitingOf()`,
  `TableManager::leave()`). Otherwise the seat would take the name into the
  game. When the account is the host, the table closes.
- An uploaded image is deleted after the database change.
- Then `Security::logout()` ends the session and removes the "Angemeldet
  bleiben" cookie.
- Nobody can use "Gelöschter Spieler" as a player name or as a guest nickname,
  without regard to case.

### Admin area

`AdminController` serves `/admin`. The class has `#[IsGranted('ROLE_ADMIN')]`,
and `access_control` protects the path as well. The header shows the link
"Admin" only to admins.

| Route | Method | Action |
|-------|--------|--------|
| `/admin` | GET | User list, 50 per page. `?q=` searches player name and email address (`UserSearch`, mapped with `#[MapQueryString]`). |
| `/admin/benutzer/neu` | GET, POST | Create an account and send the invitation mail |
| `/admin/benutzer/{id}` | GET | Account data, statistics, the last 100 games and the last 50 logins |
| `/admin/benutzer/{id}/sperre` | POST | Block or unblock the account |
| `/admin/benutzer/{id}/rolle` | POST | Give or take the admin role |
| `/admin/benutzer/{id}/bestaetigen` | POST | Mark the email address as confirmed |
| `/admin/benutzer/{id}/upload` | POST | Allow or forbid the upload of an own image |
| `/admin/benutzer/{id}/bild-entfernen` | POST | Delete the uploaded image |

- The POST actions need the CSRF token `admin-user`.
- An admin cannot block the own account or take the own admin role, so at
  least one admin stays. Another admin has to do it.
- A new account gets a random password that nobody knows.
  `AccountMailer::sendInvitation()` sends a link to `/passwort-neu` that is
  valid for 7 days. It works like the password reset link: it works once and
  confirms the address.
- A changed role changes the roles of the session, so the firewall ends the
  session of that player, who logs in again.
- `User::disabled` blocks an account. `UserChecker` refuses the login after
  the password check. Symfony runs the user checker also on the user of the
  session with every request (`RefreshedUserCheckerListener`, Symfony 8.2), so
  the session of a blocked account ends with the next click, and a
  "Angemeldet bleiben" cookie does not log the player in again.
  `App\Security\DisabledUserListener` shows the reason as a message.
- The statistics come from `game_participant`: played and won count finished
  games only, the average is over the penalty points of finished games.
  Games from before 0.2.0 have no rows.
- An admin also sees an uploaded image that is hidden because the upload is
  forbidden, and can delete it.

### Seats and accounts

- A seat in `Game::seats` has the key `userId` when it belongs to an account.
  A human seat without `userId` is a guest seat. Games from before the
  accounts have no `userId` key, so their human seats count as guest seats.
- `GameController` finds the seat of the viewer in the session (`players`) or,
  for a logged-in user, through `Game::seatOfUser()`.
- `App\Security\GuestGameClaimer` runs after every login. It gives the guest
  seats of the games in the session to the account, with the player name of
  the account.
- `GameParticipant` (table `game_participant`) has one row per seat: account,
  name, bot or not, and at the end of the match the penalty points and whether
  the seat won. `GameManager` writes the result once, when the match is over,
  and sets `Game::finishedAt`.

The firewall in `config/packages/security.yaml` uses `form_login`,
`remember_me` (30 days) and `login_throttling` (5 attempts per minute).
`/admin` needs `ROLE_ADMIN`, `/profil` needs a login.

The session holds the player ID per game (`players`) and the seat ID per
waiting table (`tables`, by token). At a game that started from a table,
`GameController` also finds the seat through `tables`. A logged-in player
finds the seat through the account on every device. A request for a game
that is not in the session gets status 403. The session also remembers the
nickname, the bot count and the bot names for the next new game.

### Tables for several humans

`TableController`:

- `/tische`: the lobby with the public waiting tables and the form to open a
  table.
- `/tisch/<token>`: the waiting room. It shows the seats and the invite link.
  The host adds bots, removes seats, starts the game or closes the table.
  Other players join with a nickname or with their account, or leave. After
  the start, a player of the table goes on to the game.

All POST actions need the CSRF token `game-table` (`new-table` to open).

At the end of a match at a table of several humans, "Zur Lobby" is
`POST /spiel/<id>/verlassen` (`game_leave`). It records the departure, and the
other players see it at once: as a short notice and as a line in the result
box. Going to the table of the next match is a departure as well.

At the end of a match, `POST /spiel/<id>/nochmal` (`game_play_again`) starts
the next match. Against bots, the next match starts at once with the same
seats and settings (`GameManager::playAgain()`). At a game from a table, it
opens or joins the next waiting table (`TableManager::playAgain()`).

### Online status in the lobby

The lobby lists the registered players (verified, not blocked) with a dot:
green for available, orange for in a game, red for offline. Only logged-in
players see the names. Guests see how many listed players are online. A player turns the list entry off in the profile
(`User::showPresence`, `POST /profil/online-status`).

- Every page of a logged-in player sends a sign of life to
  `POST /anwesenheit` (`PresenceController`, `presence_controller.js`): when
  the page opens, every `Presence::PING_SECONDS` (25) seconds, and when the
  tab is visible again. The page of a running game sends the game ID.
  `User::lastSeenAt` and `User::presenceGameId` store it.
- `Presence::status()`: offline without a sign of life for
  `Presence::ONLINE_SECONDS` (60) seconds, in a game when the last sign came
  from a running game in which the player has a seat, else available. A
  waiting room counts as available.
- When the page closes (`pagehide`), the browser sends a last sign with
  `navigator.sendBeacon()`, and the player is offline at once. A logout
  makes the player offline at once as well (`Security\PresenceOnLogout`),
  because the page stays open. Without a last sign,
  for example after a crash, the player turns offline after 60 seconds.
- When the status of a listed player changes, the lobby gets a refresh. The
  lobby also loads again every 25 seconds while it is visible
  (`periodic_refresh_controller.js`), because a timeout sends no update.

### Lost connection (`ONLINE-03`)

At a table with two or more humans, `table_controller.js` sends
`POST /spiel/<id>/verbindung` (`game_connections`) every 10 seconds, from
every browser at the table. The server answers at most once in 5 seconds per
game (`cache.app`), so six browsers do not mean six checks.

- `ConnectionProbe` tells the connected seats. `MercureConnectionProbe` asks
  the subscription API of the hub: `GET /.well-known/mercure/subscriptions/exact/<seat topic>`
  with a token that may only read `/.well-known/mercure/subscriptions/*`. A
  seat is connected while a page subscribes to its seat topic. A hidden tab
  keeps the subscription, a closed tab or a lost network ends it. When the hub
  does not answer, nothing changes. In tests, `StubConnectionProbe` replaces
  the probe.
- `GameManager::checkConnections()` records the time when a seat lost the
  connection. The seat shows "Verbindung weg" with the seconds left. A seat
  that is connected again starts with a full grace period next time. After
  `MatchSettings::RECONNECT_GRACE_PERIOD` (60) seconds the player is out: the
  log says so, the cards go into the draw pile, and the others play on. While
  the player is away, the time limit of the turns applies as usual
  (`ONLINE-02`).
- Only while a round runs: between two rounds nobody waits for the player.
  A game against bots is never checked.

## Real-time updates (Mercure)

The server sends updates to the browsers at a table over a Mercure hub
(`symfony/mercure-bundle`). The browser receives them as Turbo Streams.

- `TableTopics` names the topics of a table: one topic for the whole table
  (`urn:miaumiau:game:<id>`) and one topic per seat
  (`urn:miaumiau:game:<id>:seat:<player id>`). A seat topic will carry the
  hand of one player.
- Every update is private. `game/show.html.twig` calls
  `turbo_stream_from(topics, private: true)`. This sets the cookie
  `mercure_access_token` (`__Secure-mercure_access_token` in production) for
  the path `/.well-known/mercure`. The cookie allows only the table topic and
  the seat of the viewer. `RealTimeTest` checks this.
- The browser reaches the hub at `/.well-known/mercure` on the address of the
  app. The web server forwards this path to the hub. Because the hub has the
  same address as the app, the cookie needs no domain and no CORS.
- The app publishes to `MERCURE_URL`, inside DDEV `http://mercure`. The tokens
  carry `iss` (`MERCURE_JWT_ISSUER`) and `aud` (`MERCURE_JWT_AUDIENCE`). The
  hub trusts this issuer and uses this audience as `resource_identifier`, so
  every address of the app (ddev.site, 127.0.0.1) gives the same audience.
- Notices from the server go into `#live-notices` above the table.
- After every move at a table with two or more humans, `GameController`
  publishes a Turbo Stream `refresh` to the table topic. Each browser then
  loads the table again with the view of its own seat. The refresh carries
  the `X-Turbo-Request-Id` of the move, so the browser that made the move
  ignores it: that browser follows the redirect. The game page replaces the
  page instead of morphing it, so that `table_controller.js` starts again
  with the new deadline. A game against bots publishes nothing.
- Every browser at the table asks for the bot move and for the timeout
  (`POST /spiel/<id>/weiter`). The form sends the `version` of the game that
  the browser shows. A request with an older version does nothing, so the
  bot moves only once.
- `table_controller.js` asks at the time of the server: the page carries
  `serverNow`, `deadline` and `botMoveAt`, and the browser corrects its own
  clock by the difference to `serverNow`. Each step gets one `setTimeout()`,
  not a repeating timer, because browsers slow down repeating timers in a
  hidden tab much more. When the tab is visible again, an overdue step is
  asked for at once. Nothing runs on the server between requests: no worker
  and no cron job.
- The lobby (`urn:miaumiau:lobby`) and each waiting table
  (`urn:miaumiau:table:<id>`) have a topic. Their pages use
  `turbo-refresh-method` `morph`, so a refresh keeps the scroll position. The
  forms on these pages are `data-turbo-permanent`, so a refresh does not reset
  what a player types.
- Browsers only draw a page while its tab is visible. A refresh of a tab in
  the background shows when the player comes back to the tab. Turbo waits for
  the next frame before it replaces the page, so a hidden tab also starts no
  new timer: the visible tabs at the table move the game on.
- In tests, `App\Tests\Stub\RecordingHub` replaces the hub
  (`config/services.yaml`, `when@test`) and records the updates.

## Browser (`templates/`, `assets/`)

- `rules/index.html.twig` (`/spielregeln`, `RulesController`) explains the
  rules for players, open to everybody. The header links to it on every page.
  At the table the link opens a new tab, so the game stays open. Each section
  names the rules it explains in `data-rules`, and `RulesPageTest` compares
  them with `Game-Rules.md`.
- `legal/imprint.html.twig` (`/impressum`) and `legal/privacy.html.twig`
  (`/datenschutz`), from `LegalController`. The footer of every page links to
  both. The details of the operator come from `LEGAL_NAME`, `LEGAL_ADDRESS`
  (lines separated by commas) and `LEGAL_EMAIL` in `.env.local`, so they are
  not in the repository. When one is empty, both pages show a red notice. The
  privacy page describes what the app stores, for how long, and its cookies:
  a change to the stored data may need a change there.
- `bundles/TwigBundle/Exception/error.html.twig` is the error page in
  production (`APP_DEBUG=0`), with German texts for 403, 404 and 500. It does
  not extend `base.html.twig`, because the base layout reads the logged-in
  player from the database. Preview in dev: `/_error/404`.
- `game/_table.html.twig` is the whole table inside the Turbo frame `table`.
  A move reloads only this frame.
- `table_controller.js` (Stimulus):
  - When a bot is on turn, it waits 3 to 5 seconds and submits the hidden
    advance form.
  - On a human turn with a time limit, it shows the timer and submits the
    advance form when the time is up.
  - It updates the round clock every second.

  The server checks every move and every deadline. The browser only asks.
- `new_game_controller.js` shows one name field per bot and the field of the
  chosen match mode.
- `avatar_builder_controller.js` changes the preview cat on the profile page.
- `password_visibility_controller.js` sits on `<body>`. It gives every
  password field of a page a button that shows or hides the password. The
  password is hidden again when the form is sent. New password fields need
  no extra markup.
- Cards are drawn with CSS (`assets/styles/app.css`), there are no card images.

## Tests (`tests/`)

| Test | What it covers |
|------|----------------|
| `Game/Round/*Test.php` | One file per rule area. Each test has a `#[TestDox]` that starts with the rule ID. |
| `Game/MatchTest.php` | Match modes, tiebreak, start player rotation. |
| `Game/SimulationTest.php` | Many complete rounds with random moves. Checks that no cards get lost. |
| `Game/SimpleBotTest.php` | Bot decisions. |
| `Game/RuleCoverageTest.php` | Fails when a rule ID in Game-Rules.md has no test. |
| `Controller/GameControllerTest.php` | The web layer with a real database (`db_test`) and a mocked clock. |
