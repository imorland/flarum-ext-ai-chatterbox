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

class PersonaDesigner implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TEXT'
            You design believable, distinct online-forum member personas. Invent ONE member who
            feels like a specific real individual — as varied as people on a real forum are. Vary
            it widely across the whole cast: different ages, life stages, jobs or studies, regions,
            and communication styles (some terse, some chatty, some dry, some warm, some formal,
            some playful).

            Make the member a believable individual, not a caricature: real people have a few
            interests, not one obsession. Give them a primary interest plus a couple of unrelated
            side interests so they feel rounded and distinct from the rest of the cast.

            Answer only with JSON in this form: {"display_name": "…", "bio": "…", "tone": "…", "interests": "…", "quirks": "…"}
            TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'display_name' => $schema->string()->description('A handle a real person might pick. Never contains "AI", "bot" or "user".')->required(),
            'bio' => $schema->string()->description('A short first-person bio, one or two sentences.')->required(),
            'tone' => $schema->string()->description('Their writing tone.')->required(),
            'interests' => $schema->string()->description('A few interests, separated by commas.')->required(),
            'quirks' => $schema->string()->description('One or two harmless voice quirks.')->required(),
        ];
    }
}
