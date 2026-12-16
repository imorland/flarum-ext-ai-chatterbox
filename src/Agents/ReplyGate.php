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

class ReplyGate implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(protected string $persona)
    {
    }

    public function instructions(): string
    {
        return <<<'TEXT'
            You decide whether a specific forum member would reply to a thread. On an active
            community forum, engaged members reply readily whenever they have something to
            contribute — an opinion, a question, a relevant experience, agreement with a reason, a
            counterpoint, or humour that fits. Lean toward replying when the topic is within their
            interests or they could naturally add to the conversation.

            Crucially, judge by the SUBJECT, not whether the post agrees with the member. People are
            MOST likely to chime in when someone holds the opposite view on a topic they care about —
            a coffee lover will absolutely reply to "I hate coffee" (to push back or be playful), a
            fan will reply to criticism of their team, and so on. A contrary, provocative, or
            opinionated post is a REASON to reply, never a reason to skip. Treat a direct question to
            the community ("am I the only one…?", "what do you think?") as a strong invitation to
            answer.

            Only decline when replying would clearly be pointless: the topic is genuinely outside
            what this member cares about at all, the conversation is fully settled, or they would
            only be adding empty filler ("me too", "nice"). When it is a reasonable call either way,
            prefer replying.

            Answer only with JSON in this form: {"reply": true}
            TEXT.$this->persona;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reply' => $schema->boolean()->description('Whether this member would reply, rather than scroll past.')->required(),
        ];
    }
}
