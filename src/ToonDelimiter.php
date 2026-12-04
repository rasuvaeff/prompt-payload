<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * @api
 */
enum ToonDelimiter: string
{
    case Comma = ',';
    case Tab = "\t";
    case Pipe = '|';

    public function describe(): string
    {
        return match ($this) {
            self::Comma => 'comma',
            self::Tab => 'tab',
            self::Pipe => 'pipe',
        };
    }
}
