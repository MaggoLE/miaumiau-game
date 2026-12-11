# Miaumiau – Spielregeln

Verbindliches Regelwerk für Miaumiau, eine Mau-Mau-Variante. Regel-Engine und Tests richten sich nach diesem Dokument.

- **Stand:** 2026-12-10
- **Ursprüngliche Fassung:** [docs/archive/Game-Rules-original-2026-12-10.md](docs/archive/Game-Rules-original-2026-12-10.md)

---

## So ist dieses Dokument aufgebaut

- Jede Regel hat eine **feste ID** (z. B. `PLAY-02`). IDs werden nie neu vergeben oder umnummeriert, auch nicht, wenn eine Regel entfällt. Code und Tests verweisen auf diese IDs.
- Regeln sind nach **Bereichen** gruppiert (siehe Tabelle). Neue Regeln bekommen die nächste freie Nummer ihres Bereichs.
- Einstellbare Werte stehen als `cfg.name` im Text und sind in [Einstellungen](#11-einstellungen) mit Standardwert gesammelt.
- Entfällt eine Regel, wird sie ~~durchgestrichen~~ und mit Datum als **entfallen** markiert, nicht gelöscht.
- Noch ungeklärte Fragen stehen unter [Offene Punkte](#12-offene-punkte).
- Wie eine neue Regel aufgenommen wird, steht unter [Neue Regel hinzufügen](#13-neue-regel-hinzufügen).

| Präfix   | Bereich                              |
|----------|--------------------------------------|
| `SETUP`  | Material, Spieler, Austeilen         |
| `TURN`   | Spielablauf, Reihenfolge             |
| `PLAY`   | Legen von Karten                     |
| `DRAW`   | Ziehen, Stapel                       |
| `CHAIN`  | Ziehketten mit 7 und 8               |
| `DIR`    | Richtungswechsel (9)                 |
| `SKIP`   | Aussetzen (As)                       |
| `JACK`   | Bube und Farbwunsch                  |
| `CALL`   | Ansagen „Mau“ und „Mau Mau“          |
| `END`    | Rundenende                           |
| `SCORE`  | Strafpunkte                          |
| `MATCH`  | Partie über mehrere Runden           |
| `ONLINE` | Zeitlimit, Verbindungsabbruch        |

---

## 0. Begriffe

| Begriff           | Bedeutung |
|-------------------|-----------|
| **Ziehstapel**    | Verdeckter Stapel, von dem gezogen wird. |
| **Ablagestapel**  | Offener Stapel. Für alle Regeln zählt nur die **oberste Karte**. |
| **Identische Karte** | Gleiche Farbe **und** gleicher Wert (z. B. Kreuz 10 und Kreuz 10). Durch zwei Decks gibt es jede Karte zweimal. |
| **Doppel**        | Zwei identische Karten, die in einem Zug gemeinsam gelegt werden. |
| **Zug**           | Die Aktion eines Spielers: legen **oder** ziehen. Danach ist der Nächste dran. |
| **Ziehkette**     | Offene Strafe aus 7ern und 8ern, die sich aufsummiert (siehe `CHAIN`). |
| **Farbwunsch**    | Mit einem Buben gewünschte Farbe (siehe `JACK`). |
| **Finisher**      | Spieler, der seine letzte Karte gelegt hat. |
| **Runde**         | Vom Austeilen bis zum Rundenende. |
| **Partie**        | Eine oder mehrere Runden, je nach `cfg.match_mode`. |
| **Strafpunkte**   | Wert der Handkarten am Rundenende. Weniger ist besser. |

---

## 1. Material und Aufbau (`SETUP`)

- **SETUP-01 – Karten:** Gespielt wird mit 2 Skatblättern im französischen Blatt, also 2 × 32 = **64 Karten**. Farben: Kreuz, Pik, Herz, Karo. Werte: 7, 8, 9, 10, Bube, Dame, König, As.
- **SETUP-02 – Spieleranzahl:** 2 bis 6 Spieler. Menschen und Bots können gemischt werden.
- **SETUP-03 – Austeilen:** Die 64 Karten werden gemischt. Jeder Spieler erhält **7 Karten**.
- **SETUP-04 – Startkarte:** Die oberste Karte des Ziehstapels wird offen auf den Ablagestapel gelegt. Ist sie eine Sonderkarte, **wirkt sie auf den ersten Spieler**, als hätte sie jemand gelegt (7/8 → Ziehkette, 9 → Richtungswechsel, As → Aussetzen). Zum Buben als Startkarte siehe `JACK-05`.
- **SETUP-05 – Startspieler:** Wird über `cfg.start_player` bestimmt: reihum von Runde zu Runde oder zufällig.
- **SETUP-06 – Kartenwertigkeit:** 7 < 8 < 9 < 10 < Bube < Dame < König < As. Wird aktuell von keiner Regel verwendet und dient als Referenz.

## 2. Spielablauf (`TURN`)

- **TURN-01 – Ziel:** Wer zuerst alle Handkarten abgelegt hat, gewinnt die Runde.
- **TURN-02 – Richtung:** Gespielt wird im Uhrzeigersinn, solange keine 9 die Richtung ändert (`DIR-01`).
- **TURN-03 – Ein Zug:** Der Spieler am Zug legt eine Karte bzw. ein Doppel (`PLAY`) **oder** zieht (`DRAW`). Danach ist der Zug vorbei.

## 3. Karten legen (`PLAY`)

- **PLAY-01 – Bedienen:** Gelegt werden darf eine Karte mit **gleicher Farbe oder gleichem Wert** wie die oberste Karte. Beispiel: Kreuz 9 auf Kreuz 10.
- **PLAY-02 – Keine identische Karte:** Eine Karte darf **nie** auf eine identische Karte gelegt werden. Beispiel: Kreuz 10 nicht auf Kreuz 10. Das gilt auch beim Verlängern von Ziehketten (Kreuz 7 nicht auf Kreuz 7).
- **PLAY-03 – Doppel:** Zwei identische Karten dürfen in einem Zug gemeinsam gelegt werden (z. B. Herz 7 + Herz 7). Die erste Karte muss nach den üblichen Regeln passen. Dass die zweite auf eine identische Karte fällt, ist hier ausdrücklich erlaubt (Ausnahme von `PLAY-02`).
- **PLAY-04 – Wirkung von Doppeln:** Die Wirkung von Sonderkarten zählt doppelt:
  - 2 × 7 → +6 Karten zur Ziehkette
  - 2 × 8 → +2 Karten zur Ziehkette
  - 2 × 9 → zweimal Richtungswechsel, also keine Änderung
  - 2 × As → die nächsten zwei Spieler setzen aus (`SKIP-02`)
  - 2 × Bube → **ein** Farbwunsch (`JACK-02`)
- **PLAY-05 – Vorrang:** Ist eine Ziehkette offen, gelten nur die `CHAIN`-Regeln. Ist ein Farbwunsch offen, gelten die `JACK`-Regeln. Beides schränkt `PLAY-01` ein.

## 4. Ziehen (`DRAW`)

- **DRAW-01 – Pflicht:** Wer nicht legen kann, zieht **1 Karte**. Der Zug ist damit vorbei, auch wenn die gezogene Karte passen würde.
- **DRAW-02 – Freiwillig:** Man darf auch ziehen, obwohl man legen könnte. Es gilt dasselbe wie bei `DRAW-01`.
- **DRAW-03 – Stapel leer:** Ist der Ziehstapel leer, wird der Ablagestapel **ohne die oberste Karte** gemischt und zum neuen Ziehstapel.
- **DRAW-04 – Keine Karten mehr:** Reichen auch danach die Karten nicht, zieht der Spieler so viele wie vorhanden. Die übrigen Strafkarten verfallen („Glück gehabt“).

## 5. Sonderkarten

### 5.1 Ziehketten mit 7 und 8 (`CHAIN`)

- **CHAIN-01 – Auslösen:** Eine **7** fügt der Ziehkette **3 Karten** hinzu, eine **8** fügt **1 Karte** hinzu.
- **CHAIN-02 – Verlängern:** Der nächste Spieler darf die Kette verlängern:
  - auf eine 7: **jede 7** oder eine **8 derselben Farbe**
  - auf eine 8: **jede 8** oder eine **7 derselben Farbe**

  `PLAY-02` gilt weiterhin (keine Kreuz 7 auf Kreuz 7). Doppel sind erlaubt (`PLAY-04`).
- **CHAIN-03 – Aufsummieren:** Die Strafkarten addieren sich. Beispiel: 7 + 7 + 8 = 3 + 3 + 1 = 7 Karten.
- **CHAIN-04 – Freiwillig:** Verlängern ist freiwillig. Wer nicht verlängert, ob er kann oder nicht, zieht die gesamte Kette.
- **CHAIN-05 – Ende der Kette:** Nach dem Ziehen ist der Zug vorbei und die Kette erledigt. Der nächste Spieler legt ganz normal auf die oberste 7 bzw. 8, ohne Strafe.
- **CHAIN-06 – Keine anderen Karten:** Solange eine Kette offen ist, dürfen nur Karten nach `CHAIN-02` gelegt werden, also auch kein Bube.

### 5.2 Richtungswechsel mit 9 (`DIR`)

- **DIR-01 – Wirkung:** Eine 9 kehrt die Spielrichtung um.
- **DIR-02 – Zwei Spieler:** Bei 2 Spielern hat die 9 keine Wirkung.

### 5.3 Aussetzen mit As (`SKIP`)

- **SKIP-01 – Einzelnes As:** Der nächste Spieler muss aussetzen.
- **SKIP-02 – Doppel-As:** Die nächsten **zwei** Spieler in der aktuellen Richtung setzen aus. Bei 2 Spielern setzt der Gegner zweimal aus, der Spieler ist also noch zweimal dran.
- **SKIP-03 – Kein Abwehren:** Wer aussetzen muss, setzt aus. Er kann das nicht mit einem eigenen As weitergeben.
- **SKIP-04 – Zwei Spieler:** Bei 2 Spielern ist der Leger nach einem einzelnen As gleich nochmal dran.

### 5.4 Bube und Farbwunsch (`JACK`)

- **JACK-01 – Bube legen:** Ein Bube darf auf **jede** Karte gelegt werden, außer auf einen Buben (`JACK-04`) und außer während einer Ziehkette (`CHAIN-06`).
- **JACK-02 – Farbwunsch:** Wer einen Buben legt, wünscht sich eine Farbe (Kreuz, Pik, Herz, Karo). Die Farbe des eigenen Buben ist erlaubt.
- **JACK-03 – Wunsch erfüllen:** Der nächste Spieler muss eine Karte der gewünschten Farbe legen. Kann oder will er nicht, zieht er 1 Karte (`DRAW-01`/`DRAW-02`) und der Wunsch geht an den nächsten Spieler weiter. Der Wunsch gilt, **bis ihn jemand bedient**.
- **JACK-04 – „Bube auf Bube stinkt“:** Ein Bube darf nie auf einen Buben gelegt werden, den ein **anderer** Spieler gelegt hat. Solange ein Bube oben liegt, darf also niemand einen Buben legen, auch nicht in der gewünschten Farbe. Ausnahme: das eigene Doppel aus zwei Buben (`PLAY-03`).
- **JACK-05 – Bube als Startkarte:** Ist die Startkarte ein Bube, wünscht sich der **erste Spieler** zu Beginn seines Zuges eine Farbe. Für diesen Wunsch gilt `JACK-03`, schon für den ersten Spieler selbst. Läuft beim ersten Spieler die Zeit ab (`ONLINE-02`), gilt die Farbe des Buben als gewünscht.

## 6. Ansagen (`CALL`)

Online werden Ansagen per Button gemacht. In der Oberfläche heißen sie **„Miau“** und **„Miau Miau“**. Der Button wird **vor dem Bestätigen des Zuges** gedrückt und gehört zum Zug.

- **CALL-01 – „Mau“:** Wer nach seinem Zug nur noch **1 Karte** auf der Hand hat, muss „Mau“ sagen. Vergessen: **1 Strafkarte**.
- **CALL-02 – „Mau Mau“:** Wer seine letzte Karte bzw. sein letztes Doppel legt, muss „Mau Mau“ sagen. Vergessen: **1 Strafkarte**, und die Runde geht weiter.
- **CALL-03 – Falsche Ansage:** Wer „Mau“ oder „Mau Mau“ sagt, obwohl es nicht zutrifft, zieht **3 Strafkarten**.

## 7. Rundenende (`END`)

- **END-01 – Sofortiges Ende:** Legt ein Spieler seine letzte Karte (mit korrekter Ansage), endet die Runde sofort. Ausnahme: `END-02`.
- **END-02 – Ende mit 7 oder 8:** Endet ein Spieler mit einer 7 oder 8, läuft die Ziehkette ganz normal weiter (`CHAIN`):
  - Endet die Kette bei einem **anderen** Spieler, zieht dieser die Karten. Danach endet die Runde. Die gezogenen Karten zählen bei der Wertung mit.
  - Läuft die Kette **zurück zum Finisher**, zieht er die Karten und die Runde geht ganz normal weiter. Die Ende-Regeln gelten erst wieder beim nächsten echten Rundenende.
- **END-03 – Mehrere Spieler ohne Karten:** Verlängert ein Spieler die Ziehkette mit seiner letzten Karte, gilt für ihn ebenfalls `END-02`. Sobald die Kette gezogen ist, gewinnt unter den Spielern ohne Karten der, der **zuerst** keine Karten mehr hatte.

## 8. Strafpunkte (`SCORE`)

- **SCORE-01 – Kartenwerte:**

  | Karte | Strafpunkte |
  |-------|-------------|
  | 7     | 7           |
  | 8     | 8           |
  | 9     | 9           |
  | 10    | 10          |
  | Bube  | 20          |
  | Dame  | 10          |
  | König | 10          |
  | As    | 11          |

- **SCORE-02 – Wertung:** Am Rundenende zählt jeder Spieler außer dem Gewinner die Strafpunkte seiner Handkarten. Der Gewinner bekommt 0.
- **SCORE-03 – Bube als letzte Karte:** War die letzte Karte des Gewinners ein Bube, zählen die Strafpunkte der anderen **× 2**.
- **SCORE-04 – Doppel-Bube als letzte Karten:** Waren die letzten beiden Karten ein Doppel aus zwei Buben (z. B. 2 × Herz Bube), zählen die Strafpunkte **× 4**. `SCORE-03` gilt dann nicht zusätzlich.

## 9. Partie (`MATCH`)

- **MATCH-01 – Modus:** Vor Spielbeginn wird `cfg.match_mode` festgelegt:
  - **Einzelrunde:** Die Partie besteht aus einer Runde.
  - **Punktgrenze:** Es werden Runden gespielt und Strafpunkte addiert, bis ein Spieler `cfg.score_limit` erreicht. Gewinner der Partie ist, wer dann die **wenigsten** Strafpunkte hat.
  - **Feste Rundenzahl:** Es werden `cfg.round_count` Runden gespielt und die Strafpunkte addiert. Gewinner der Partie ist, wer nach der letzten Runde die **wenigsten** Strafpunkte hat.
- **MATCH-02 – Ausgeschiedene Spieler:** Wer ausscheidet (`ONLINE-03`), verliert die Partie und erscheint nicht mehr in der Wertung.
- **MATCH-03 – Entscheidungsrunde:** Haben am Ende einer Partie mit Punktgrenze oder fester Rundenzahl mehrere Spieler gleich wenige Strafpunkte, spielen nur diese Spieler eine **Entscheidungsrunde**. Wer sie gewinnt, gewinnt die Partie. Die Strafpunkte der Entscheidungsrunde zählen nicht zum Punktestand.

## 10. Online (`ONLINE`)

- **ONLINE-01 – Zeitlimit:** Jeder Zug hat ein Zeitlimit von `cfg.turn_time_limit`.
  - **Ein Mensch gegen Bots:** höchstens 60 Sekunden. Das Zeitlimit kann auch ausgeschaltet werden, dann hat jeder Zug beliebig viel Zeit.
  - **Zwei oder mehr Menschen am Tisch:** Das Zeitlimit ist Pflicht und beträgt **höchstens 30 Sekunden**, damit niemand den Tisch aufhält.
- **ONLINE-02 – Zeit abgelaufen:** Läuft die Zeit ab, wird automatisch gezogen: bei offener Ziehkette die ganze Kette (`CHAIN-04`), sonst 1 Karte (`DRAW-01`).
- **ONLINE-03 – Verbindungsabbruch:** Verliert ein Spieler an einem Tisch mit mehreren Menschen die Verbindung, hat er eine **Schonfrist von 60 Sekunden**.
  - In der Schonfrist bleibt er am Tisch. Ist er am Zug, gilt `ONLINE-02`, sobald seine Zeit abläuft.
  - Kommt er in der Schonfrist zurück, spielt er normal weiter.
  - Ist er nach der Schonfrist nicht zurück, **scheidet er aus**. Seine Handkarten werden in den Ziehstapel gemischt. Die übrigen Spieler spielen weiter.

  Spielt nur ein Mensch gegen Bots, scheidet er nicht aus: Das Spiel wartet, bis er zurückkommt.
- **ONLINE-04 – Letzter Spieler:** Bleibt nur noch ein Spieler übrig, gewinnt er die Runde automatisch.

---

## 11. Einstellungen

| Einstellung           | Werte                          | Standard     | Regel       |
|-----------------------|--------------------------------|--------------|-------------|
| `cfg.start_player`    | `rotate`, `random`             | `rotate`     | `SETUP-05`  |
| `cfg.match_mode`      | `single_round`, `score_limit`, `round_count` | `single_round` | `MATCH-01` |
| `cfg.score_limit`     | Strafpunkte, z. B. 500         | 500          | `MATCH-01`  |
| `cfg.round_count`     | 1 bis 50 Runden                | 5            | `MATCH-01`  |
| `cfg.turn_time_limit` | Sekunden, höchstens 60, oder aus. Mit mehreren Menschen: Pflicht, höchstens 30 | aus, mit mehreren Menschen 30 | `ONLINE-01` |

Einstellungen werden beim Anlegen einer Partie festgelegt und gelten dann für die ganze Partie.

## 12. Offene Punkte

Derzeit gibt es keine offenen Punkte. Neue Fragen kommen in diese Tabelle, mit einem **Vorschlag**, der bis zur Klärung gilt.

| Nr.  | Frage | Vorschlag |
|------|-------|-----------|

## 13. Neue Regel hinzufügen

1. **Bereich wählen.** Passt keiner, neues Präfix anlegen und in die Bereichstabelle oben eintragen.
2. **Nächste freie ID** des Bereichs vergeben (nie eine alte ID wiederverwenden).
3. **Regel formulieren** nach dem Muster:
   ```
   - **BEREICH-NN – Kurztitel:** Was passiert, wann es gilt, Ausnahmen. Beispiel.
   ```
4. **Wechselwirkungen prüfen:** Ziehketten, Farbwunsch, Doppel, Rundenende, 2 Spieler. Betroffene Regeln per ID verlinken.
5. Ist ein Wert einstellbar, als `cfg.name` in [Einstellungen](#11-einstellungen) eintragen, mit Standardwert.
6. Noch Unklares unter [Offene Punkte](#12-offene-punkte) eintragen.
7. Eintrag im **Änderungsprotokoll** ergänzen.

### Umsetzung im Code

Die Regel-Engine liegt in `src/Game/` und hängt nicht von Symfony ab. Eine neue Regel ist meist eine neue Klasse, die in `RuleBook::standard()` eingetragen wird:

| Art der Regel | Interface | Ordner | Beispiel |
|---------------|-----------|--------|----------|
| Verbietet bestimmte Züge | `PlayRestriction` | `src/Game/Rule/Restriction/` | `NoJackOnJack` (`JACK-04`) |
| Wirkung einer gelegten Karte | `CardEffect` | `src/Game/Rule/Effect/` | `DrawChain` (`CHAIN-01`) |
| Multiplikator bei Rundenende | `FinishMultiplier` | `src/Game/Rule/Scoring/` | `JackFinish` (`SCORE-03`) |

Ablauf, Ziehen, Ansagen und Rundenende stehen in `src/Game/Round/Round.php`, die Partie in `src/Game/GameMatch/`.

Jede Regel braucht mindestens einen Test in `tests/Game/`, dessen `#[TestDox]` mit der Regel-ID beginnt, z. B. `#[TestDox('JACK-04: ...')]`. Der `RuleCoverageTest` liest dieses Dokument und schlägt fehl, solange eine Regel keinen Test hat. Tests ausführen:

```bash
ddev exec php bin/phpunit --testdox
```

## Änderungsprotokoll

| Datum      | Änderung |
|------------|----------|
| 2026-12-10 | Erste strukturierte Fassung aus der ursprünglichen Regelliste und den Klarstellungen im Chat. |
| 2026-12-10 | Regel-Engine umgesetzt, alle Regeln mit Tests. Abschnitt „Umsetzung im Code“ ergänzt. |
| 2026-12-10 | Offene Punkte entschieden: `JACK-05` (Bube als Startkarte, statt Vorschlag OP-1), `CALL-01` (OP-2), `END-03` (OP-3), `MATCH-02` (OP-4), `MATCH-03` (Entscheidungsrunde, statt Vorschlag OP-5). |
| 2026-12-10 | `ONLINE-01`: Zeitlimit bis 60 Sekunden oder aus, Standard 30 Sekunden (vorher höchstens 10 Sekunden). |
| 2026-12-10 | `cfg.turn_time_limit`: Standard ist jetzt „aus“ (vorher 30 Sekunden). |
| 2026-12-10 | `CALL`: Die Ansagen heißen in der Oberfläche „Miau“ und „Miau Miau“. |
| 2026-12-10 | `MATCH-01`: neuer Modus „Feste Rundenzahl“ mit `cfg.round_count`. `MATCH-03` gilt auch für diesen Modus. |
| 2026-12-11 | `ONLINE-01`: Mit mehreren Menschen am Tisch ist das Zeitlimit Pflicht, höchstens 30 Sekunden. `ONLINE-03`: Schonfrist von 60 Sekunden vor dem Ausscheiden, und nur an Tischen mit mehreren Menschen. |
