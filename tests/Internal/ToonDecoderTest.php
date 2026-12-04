<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Internal;

use HelgeSverre\Toon\Exceptions\DecodeException;
use Rasuvaeff\PromptPayload\Internal\ToonDecoder;
use Rasuvaeff\PromptPayload\JsonObject;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ToonDecoder::class)]
final class ToonDecoderTest
{
    public function turnsObjectsIntoJsonObjectsWithStringKeys(): void
    {
        $decoded = (new ToonDecoder())->decode("b: 1\n\"7\"[2]:\n  - x\n  - y: true");

        Assert::instanceOf($decoded, JsonObject::class);
        Assert::same($decoded->keys(), ['b', '7']);
        $list = $decoded->pairs()[1][1];
        Assert::true(\is_array($list) && array_is_list($list));
        Assert::same($list[0], 'x');
        Assert::instanceOf($list[1], JsonObject::class);
        Assert::same($list[1]->pairs(), [['y', true]]);
    }

    public function anEmptyDocumentAndAListOfNumericKeysCollapse(): void
    {
        Assert::same((new ToonDecoder())->decode(''), []);
        Assert::same((new ToonDecoder())->decode("\"0\": x"), ['x']);
    }

    public function keepsScalarRoots(): void
    {
        Assert::same((new ToonDecoder())->decode('42'), 42);
        Assert::same((new ToonDecoder())->decode('"a b"'), 'a b');
    }

    public function strictModeRejectsALengthMismatch(): void
    {
        Expect::exception(DecodeException::class);

        (new ToonDecoder())->decode("[3]: a,b");
    }

    public function indentIsPassedThrough(): void
    {
        $decoded = (new ToonDecoder(indent: 4))->decode("a:\n    b: 1");

        Assert::instanceOf($decoded, JsonObject::class);
        Assert::instanceOf($decoded->pairs()[0][1], JsonObject::class);
    }

    public function strictModeIsPassedThrough(): void
    {
        $toon = "a:\n   b: 1";

        Assert::instanceOf((new ToonDecoder(strict: false))->decode($toon), JsonObject::class);
        Expect::exception(DecodeException::class);
        (new ToonDecoder())->decode($toon);
    }
}
