<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\AIChatterbox\Tests\unit;

use IanM\AIChatterbox\AiClient;
use Laravel\Ai\Contracts\Agent;
use PHPUnit\Framework\TestCase;

/**
 * Covers the validation of the model's item->tag routing decision:
 * a valid answer is honoured, "none" maps to null, and hallucinated ids/indexes are
 * rejected rather than trusted.
 */
class ClassifyRoutingTest extends TestCase
{
    /**
     * An AiClient whose structured answer is canned, so we exercise only the
     * validation in classifyItemToTag() (no network, no connection).
     *
     * @param array<string, mixed> $answer
     */
    protected function clientReturning(array $answer): AiClient
    {
        return new class($answer) extends AiClient {
            public function __construct(private array $canned)
            {
                // Skip the parent constructor (needs Settings and Ai).
            }

            protected function ask(string $feature, Agent $agent, string $prompt): array
            {
                return $this->canned;
            }
        };
    }

    /**
     * @return array<int, array{title: string, summary: string, link: string}>
     */
    protected function items(): array
    {
        return [
            ['title' => 'A', 'summary' => '', 'link' => ''],
            ['title' => 'B', 'summary' => '', 'link' => ''],
        ];
    }

    /**
     * @return array<int, array{id: int, name: string, description: string}>
     */
    protected function tags(): array
    {
        return [
            ['id' => 10, 'name' => 'World Cup', 'description' => 'football'],
            ['id' => 20, 'name' => 'Coffee', 'description' => 'coffee'],
        ];
    }

    public function test_parses_a_valid_pairing(): void
    {
        $client = $this->clientReturning(['tagId' => 20, 'itemIndex' => 1]);

        $this->assertSame(
            ['tagId' => 20, 'itemIndex' => 1],
            $client->classifyItemToTag($this->items(), $this->tags())
        );
    }

    public function test_none_response_maps_to_null(): void
    {
        $client = $this->clientReturning(['tagId' => null, 'itemIndex' => null]);

        $this->assertNull($client->classifyItemToTag($this->items(), $this->tags()));
    }

    public function test_rejects_hallucinated_tag_id(): void
    {
        $client = $this->clientReturning(['tagId' => 999, 'itemIndex' => 0]);

        $this->assertNull($client->classifyItemToTag($this->items(), $this->tags()));
    }

    public function test_rejects_out_of_range_item_index(): void
    {
        $client = $this->clientReturning(['tagId' => 10, 'itemIndex' => 7]);

        $this->assertNull($client->classifyItemToTag($this->items(), $this->tags()));
    }

    public function test_rejects_an_unusable_answer(): void
    {
        $client = $this->clientReturning([]);

        $this->assertNull($client->classifyItemToTag($this->items(), $this->tags()));
    }

    public function test_empty_inputs_short_circuit_to_null(): void
    {
        $client = $this->clientReturning(['tagId' => 10, 'itemIndex' => 0]);

        $this->assertNull($client->classifyItemToTag([], $this->tags()));
        $this->assertNull($client->classifyItemToTag($this->items(), []));
    }
}
