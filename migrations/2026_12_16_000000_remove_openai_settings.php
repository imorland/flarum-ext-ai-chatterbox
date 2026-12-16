<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Builder;

// Left in the settings table, the old OpenAI key would keep being sent to the admin panel.
return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')
            ->whereIn('key', ['ianm-ai-chatterbox.api_key', 'ianm-ai-chatterbox.model'])
            ->delete();
    },
    'down' => function (Builder $schema) {
        // Irreversible.
    },
];
