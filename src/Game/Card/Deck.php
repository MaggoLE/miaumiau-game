<?php

namespace App\Game\Card;

final class Deck
{
    /**
     * SETUP-01: two skat decks, 64 cards.
     *
     * @return list<Card>
     */
    public static function doubleSkat(): array
    {
        $cards = [];
        for ($copy = 0; $copy < 2; ++$copy) {
            foreach (Suit::cases() as $suit) {
                foreach (Rank::cases() as $rank) {
                    $cards[] = new Card($suit, $rank);
                }
            }
        }

        return $cards;
    }
}
