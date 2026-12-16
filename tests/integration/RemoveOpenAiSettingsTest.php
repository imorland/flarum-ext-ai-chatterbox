<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\AIChatterbox\Tests\integration;

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class RemoveOpenAiSettingsTest extends TestCase
{
    #[Test]
    public function it_deletes_the_old_key_and_model_only()
    {
        $this->extension('flarum-ai', 'flarum-tags', 'flarum-likes', 'ianm-ai-chatterbox');

        $this->setting('ianm-ai-chatterbox.api_key', 'sk-old');
        $this->setting('ianm-ai-chatterbox.model', 'gpt-4o-mini');
        $this->setting('ianm-ai-chatterbox.user_count', '5');
        $this->app();

        $migration = require __DIR__.'/../../migrations/2026_12_16_000000_remove_openai_settings.php';
        $migration['up']($this->database()->getSchemaBuilder());

        $this->assertSame(
            ['ianm-ai-chatterbox.user_count'],
            $this->database()->table('settings')->where('key', 'like', 'ianm-ai-chatterbox.%')->pluck('key')->all()
        );
    }
}
