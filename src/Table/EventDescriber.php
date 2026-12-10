<?php

namespace App\Table;

use App\Entity\Game;
use App\Game\Card\Card;
use App\Game\Card\Suit;
use App\Game\Round\RoundEvent;

/**
 * Turns round events into German lines for the game log.
 */
final class EventDescriber
{
    public function describe(RoundEvent $event, Game $game): ?string
    {
        $name = null === $event->playerId ? '' : $game->seatName($event->playerId);

        return match ($event->type) {
            RoundEvent::START_CARD => \sprintf('Neue Runde. Startkarte: %s. %s beginnt.', Card::fromCode($event->data['card'])->label(), $name),
            RoundEvent::CARDS_PLAYED => \sprintf('%s legt %s.', $name, $this->cards($event->data['cards'])),
            RoundEvent::CARDS_DRAWN => $this->drawn($name, $event),
            RoundEvent::DIRECTION_CHANGED => 'Die Spielrichtung wechselt.',
            RoundEvent::PLAYER_SKIPPED => \sprintf('%s muss aussetzen.', $name),
            RoundEvent::COLOR_WISHED => \sprintf('%s wünscht sich %s.', $name, Suit::from($event->data['suit'])->label()),
            RoundEvent::CALLED => \sprintf('%s: „%s!“', $name, 'mau' === $event->data['call'] ? 'Miau' : 'Miau Miau'),
            RoundEvent::PLAYER_LEFT => \sprintf('%s hat das Spiel verlassen.', $name),
            RoundEvent::ROUND_ENDED => \sprintf('%s gewinnt die Runde%s.', $name, $event->data['multiplier'] > 1 ? \sprintf(' (Strafpunkte ×%d)', $event->data['multiplier']) : ''),
            default => null,
        };
    }

    /**
     * @param list<string> $codes
     */
    private function cards(array $codes): string
    {
        $label = Card::fromCode($codes[0])->label();

        return 2 === \count($codes) ? '2× '.$label : $label;
    }

    private function drawn(string $name, RoundEvent $event): string
    {
        $count = $event->data['count'];
        $cards = 1 === $count ? 'eine Karte' : $count.' Karten';
        $line = match ($event->ruleId) {
            'CHAIN-04' => \sprintf('%s zieht %s aus der Ziehkette.', $name, $cards),
            'CALL-01' => \sprintf('%s hat „Miau“ vergessen und zieht %s.', $name, $cards),
            'CALL-02' => \sprintf('%s hat „Miau Miau“ vergessen und zieht %s.', $name, $cards),
            'CALL-03' => \sprintf('%s hat falsch angesagt und zieht %s.', $name, $cards),
            default => \sprintf('%s zieht %s.', $name, $cards),
        };
        if ($count < $event->data['requested']) {
            $line .= ' Mehr Karten gibt es nicht: Glück gehabt!';
        }

        return $line;
    }
}
