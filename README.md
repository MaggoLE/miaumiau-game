# Miaumiau

Miaumiau is an online card game based on Mau Mau, with many additional rules:
two decks, draw chains, doubles, a suit wish with jacks, calls ("Miau" and
"Miau Miau") and penalty points. The game is in German.

At the moment a player plays in the browser against 1 to 5 bots, as a guest
with a nickname or with an account. Real-time multiplayer is planned (see
[Roadmap](#roadmap)).

## Documentation

| Document | Content |
|----------|---------|
| [Game-Rules.md](Game-Rules.md) | The rule book (German). Every rule has an ID such as `JACK-04`. Code and tests refer to these IDs. |
| [docs/architecture.md](docs/architecture.md) | How the code is organized: rule engine, persistence, web layer, browser code. |
| [docs/development.md](docs/development.md) | Setup, tests, conventions, how to add a rule or a setting. |
| [docs/hosting.md](docs/hosting.md) | Requirements of the live system, setup on Uberspace, fallback for a webspace. |
| [CHANGELOG.md](CHANGELOG.md) | What changed, by version. The current version is 0.3.0. |
| [AGENTS.md](AGENTS.md) | Conventions for coding agents and for writing. |

## Features

- Tables for several humans (`/tische`): open a table, invite with a link or
  list it as public, join as a guest or with an account, fill free seats with
  bots, start. The lobby, the waiting room and the game table update live
  over Mercure.
- A player who loses the connection at a table with several humans has 60
  seconds to come back, then the player is out and the others play on.
- The lobby lists the registered players with their online status: green
  for available, orange for in a game, red for offline. Guests see only how
  many players are online. A player can turn
  this off in the profile.
- A short notice when another player calls "Miau". At the end of a match:
  play again with the same settings, change the settings, or go to the lobby.
- Rules page `/spielregeln` with the rules in plain German, for guests and
  players.
- New game form: nickname, number of bots (default 2) and their names, match
  mode, start player, time per turn.
- Match modes:
  - single round;
  - fixed number of rounds (1 to 50, default 5);
  - rounds until a player reaches a score limit (default 500 penalty points).

  In the last two modes the player with the fewest penalty points wins. A tie
  leads to a tiebreak round of the tied players.
- Time per turn: off (default) or 10 to 60 seconds. When the time is up, the
  player draws automatically.
- Accounts with email confirmation, "Angemeldet bleiben" and "Passwort
  vergessen". Guests can still play with a nickname and are marked "(Gast)".
- Profile page: player name, email address, password, avatar, and deleting
  the account. The avatar
  is a cat from a builder, or an own image when an admin allows the upload.
- Admin area: user list with search, and per user the games, statistics and
  logins. Admins create accounts with an invitation mail, block accounts,
  give the admin role and allow the image upload per player.
- Bots think for 3 to 5 seconds and show a thought bubble.
- Game log with the action number within the round and the elapsed round time.
  The result dialog shows all hands, the penalty points, the duration and the
  number of actions of the round.

## Stack

- PHP 8.5, Symfony 8.2, Doctrine ORM 3 with MariaDB 11.8
- Twig, AssetMapper, Stimulus and Turbo (no Node build step)
- PHPUnit 13
- Local environment: [DDEV](https://ddev.com/)

## Quick start

Requirements: DDEV and Docker.

```bash
ddev start
```

```bash
ddev composer install
```

```bash
ddev exec php bin/console doctrine:migrations:migrate --no-interaction
```

```bash
ddev launch
```

The game runs at https://miaumiau-game.ddev.site.

Run the tests:

```bash
ddev exec php bin/phpunit
```

The test database `db_test` is created by a `post-start` hook in
`.ddev/config.yaml`. Before the first test run, migrate it:

```bash
ddev exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
```

## Roadmap

1. Game against bots in the browser (done, 0.1.0).
2. Accounts: registration with login, profile with avatar, admin area, and
   guests with a nickname (done, 0.2.0).
3. Real-time multiplayer with Mercure: lobby with tables and online status,
   invite link, live table, time limit checked by the server, grace period
   after a lost connection (done, 0.3.0).
4. Later: statistics and more.

Before the game goes online for the public, it needs an Impressum and a
Datenschutzerklärung (it must also mention the online status in the lobby),
German error pages (403, 404, 500), and the `trusted_proxies` setting of the
server, so that the login log gets the real IP address. The live system will run on Uberspace, with a Mercure hub behind
the path `/.well-known/mercure` of the app.
[docs/hosting.md](docs/hosting.md) lists the requirements and the setup, and
how to change to polling on a webspace without long-running processes.
