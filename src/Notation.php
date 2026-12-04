<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * @api
 */
enum Notation: string
{
    case Toon = 'toon';
    case Csv = 'csv';
    case CompactJson = 'json';
    case MarkdownTable = 'markdown';
}
