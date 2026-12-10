# Changelog

All notable changes to Miaumiau are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Before 1.0.0, rules,
stored data and the interface can still change. Changes to the rules are also
listed in the change log of [Game-Rules.md](Game-Rules.md).

## [Unreleased]

### Added

- Project section in `AGENTS.md`: DDEV commands, languages, rule book, stored
  games, test and browser notes, workflow.

### Changed

- Commit messages have no `Co-Authored-By` line. `AGENTS.md` says so, and the
  history on GitHub was rewritten without it.

### Fixed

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
