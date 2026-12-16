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

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

class MemberWriter implements Agent
{
    use Promptable;

    public function __construct(protected string $instructions)
    {
    }

    public function instructions(): string
    {
        return $this->instructions;
    }
}
