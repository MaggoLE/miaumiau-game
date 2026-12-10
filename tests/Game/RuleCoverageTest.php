<?php

namespace App\Tests\Game;

use PHPUnit\Framework\TestCase;

/**
 * Every rule in Game-Rules.md needs at least one test whose TestDox starts with the rule ID.
 * A rule that is struck through (~~) is no longer in force and needs no test.
 */
final class RuleCoverageTest extends TestCase
{
    public function testEveryRuleHasATest(): void
    {
        $rules = file_get_contents(__DIR__.'/../../Game-Rules.md');
        self::assertIsString($rules);
        preg_match_all('/^- \*\*([A-Z]+-\d+) –/m', $rules, $matches);
        $ruleIds = $matches[1];
        self::assertNotEmpty($ruleIds, 'No rule IDs found in Game-Rules.md.');

        $tested = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            preg_match_all("/#\\[TestDox\\('([A-Z]+-\\d+):/", (string) file_get_contents($file->getPathname()), $found);
            array_push($tested, ...$found[1]);
        }

        $untested = array_values(array_diff($ruleIds, $tested));
        self::assertSame([], $untested, 'These rules have no test: '.implode(', ', $untested));
    }
}
