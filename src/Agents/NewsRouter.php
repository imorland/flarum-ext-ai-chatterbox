<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\AIChatterbox\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

class NewsRouter implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TEXT'
            You route news stories to the forum section (tag) they best fit. You are given a list of
            tags (each with a name and description) and a list of candidate news items. Choose the
            SINGLE best news item to start a discussion about, and the tag whose description it most
            genuinely belongs in. Only pair an item with a tag if it is a real topical fit for that
            section — do not force an item into a tag it does not suit. Favour variety: a healthy
            forum has discussions across all its sections, so prefer an item that opens up a section
            or subject the recent threads have not already covered, rather than piling onto whatever
            topic is currently busiest. If no item is a good fit for any tag, answer null for both.

            Answer only with JSON in this form: {"tagId": 3, "itemIndex": 0}
            TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tagId' => $schema->integer()->nullable()->description('The number of the chosen tag, or null when nothing fits.')->required(),
            'itemIndex' => $schema->integer()->nullable()->description('The number of the chosen news item, or null when nothing fits.')->required(),
        ];
    }
}
