<?php

namespace App\Account;

/**
 * The cat of the avatar builder. Only the chosen options are stored, the browser draws the cat as SVG.
 */
final readonly class Avatar
{
    /** Fur colors: name => [label, color, color of the pattern] */
    public const array FURS = [
        'orange' => ['Rot', '#e8923a', '#b8641c'],
        'grey' => ['Grau', '#9aa3ab', '#646d75'],
        // A black cat gets a lighter pattern, because a darker one does not show.
        'black' => ['Schwarz', '#34343a', '#6b6b78'],
        'white' => ['Weiß', '#f4f1ea', '#cdc5b4'],
        'brown' => ['Braun', '#8a5a3b', '#5a3720'],
        'cream' => ['Creme', '#ecd9b0', '#c4a36a'],
    ];

    public const array PATTERNS = [
        'plain' => 'Einfarbig',
        'tabby' => 'Getigert',
        'spots' => 'Gefleckt',
        'mask' => 'Maske',
    ];

    /** Eye colors: name => [label, color] */
    public const array EYES = [
        'green' => ['Grün', '#4f9f45'],
        'yellow' => ['Gelb', '#dcb623'],
        'blue' => ['Blau', '#3f84d1'],
        'brown' => ['Braun', '#7a4a20'],
    ];

    public const array ACCESSORIES = [
        'none' => 'Keins',
        'hat' => 'Hut',
        'glasses' => 'Brille',
        'bow' => 'Schleife',
        'crown' => 'Krone',
        'scarf' => 'Schal',
    ];

    public function __construct(
        public string $fur = 'orange',
        public string $pattern = 'plain',
        public string $eyes = 'green',
        public string $accessory = 'none',
    ) {
        if (!isset(self::FURS[$fur], self::PATTERNS[$pattern], self::EYES[$eyes], self::ACCESSORIES[$accessory])) {
            throw new \InvalidArgumentException('Unknown avatar option.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        try {
            return new self(
                (string) ($data['fur'] ?? 'orange'),
                (string) ($data['pattern'] ?? 'plain'),
                (string) ($data['eyes'] ?? 'green'),
                (string) ($data['accessory'] ?? 'none'),
            );
        } catch (\InvalidArgumentException) {
            return new self();
        }
    }

    public static function random(\Random\Randomizer $randomizer = new \Random\Randomizer()): self
    {
        $pick = static fn (array $options): string => (string) $randomizer->pickArrayKeys($options, 1)[0];

        return new self($pick(self::FURS), $pick(self::PATTERNS), $pick(self::EYES), $pick(self::ACCESSORIES));
    }

    /**
     * The same seed always gives the same cat, for example the name of a bot.
     */
    public static function fromSeed(string $seed): self
    {
        return self::random(new \Random\Randomizer(new \Random\Engine\Mt19937(crc32($seed))));
    }

    /**
     * @return array{fur: string, pattern: string, eyes: string, accessory: string}
     */
    public function toArray(): array
    {
        return ['fur' => $this->fur, 'pattern' => $this->pattern, 'eyes' => $this->eyes, 'accessory' => $this->accessory];
    }
}
