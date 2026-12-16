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

class MemberMatcher implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(protected int $limit)
    {
    }

    public function instructions(): string
    {
        return <<<TEXT
            You rank which forum members are the best fit to reply to a thread, based on how well
            their interests and personality match the topic. List the ones who would most genuinely
            have something to say, best fit first, up to {$this->limit} of them.

            Answer only with JSON in this form: {"memberIds": [12, 7]}
            TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'memberIds' => $schema->array()->items($schema->integer())->description('The numbers of the chosen members, best fit first.')->required(),
        ];
    }
}
