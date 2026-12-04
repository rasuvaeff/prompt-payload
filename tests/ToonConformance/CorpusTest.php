<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\ToonConformance;

use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Test;

/**
 * Guards the committed TOON v4.4.0 corpus (bin/import-toon-fixtures) until the
 * TOON adapter runs it: a partial import or a moved pin fails here, offline.
 */
#[Test]
#[CoversNothing]
final class CorpusTest
{
    private const string CORPUS = __DIR__ . '/corpus';

    public function isPinnedToV440WithItsLicense(): void
    {
        Assert::same(
            trim((string) file_get_contents(self::CORPUS . '/SOURCE')),
            'toon-format/spec v4.4.0 (d09c3d33e37389345a74bd96981eb96dd9be6c5e), tests/fixtures',
        );
        Assert::string((string) file_get_contents(self::CORPUS . '/LICENSE'))->contains('MIT License');
    }

    public function holdsEveryCase(): void
    {
        $counts = ['encode' => 0, 'decode-strict' => 0, 'decode-non-strict' => 0];

        foreach (glob(self::CORPUS . '/fixtures/*/*.json') ?: [] as $file) {
            $kind = basename(\dirname($file));
            /** @var array{tests: list<array{options?: array{strict?: bool}}>} $fixture */
            $fixture = json_decode((string) file_get_contents($file), associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);

            foreach ($fixture['tests'] as $case) {
                $bucket = $kind === 'encode' ? 'encode' : (($case['options']['strict'] ?? true) ? 'decode-strict' : 'decode-non-strict');
                ++$counts[$bucket];
            }
        }

        Assert::same($counts, ['encode' => 160, 'decode-strict' => 350, 'decode-non-strict' => 54]);
    }
}
