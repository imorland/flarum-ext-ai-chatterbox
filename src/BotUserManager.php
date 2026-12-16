<?php

/*
 * This file is part of ianm/ai-chatterbox.
 *
 * Copyright (c) 2026 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\AIChatterbox;

use Carbon\Carbon;
use Flarum\Ai\Exception\LimitReachedException;
use Flarum\Group\Group;
use Flarum\Group\Permission;
use Flarum\Http\DeveloperAccessToken;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Owns the lifecycle of the AI "bot" user accounts: a dedicated group to hold
 * them (so admins can identify and scope them), the permissions that group needs
 * to post, lazy creation of the accounts up to the configured count, and a
 * never-expiring developer access token per bot.
 */
class BotUserManager
{
    /**
     * Settings key under which the auto-created group's ID is cached.
     */
    public const GROUP_SETTING = 'ianm-ai-chatterbox.group_id';

    /**
     * Target number of bots whose persona should cover each enabled tag, so a
     * section always has someone who'll start and answer its threads. A tag with
     * fewer than this many interested bots is "uncovered" and gets healed.
     */
    protected const MIN_COVER_PER_TAG = 2;

    /**
     * Most bots to re-persona for coverage in a single tick — throttles API cost and
     * persona churn so adding a new tag converges over a few ticks, not in one burst.
     */
    protected const MAX_RECOVER_PER_TICK = 2;

    protected const PERSONA_RETRY_KEY = 'ianm-ai-chatterbox.persona-retry';

    protected const PERSONA_RETRY_SECONDS = 3600;

    /**
     * Global permissions the bot group needs so the JSON:API lets it post.
     * Includes "without approval" so content goes live immediately when
     * flarum/approval is enabled. Liking is governed by post visibility (no
     * permission gate), so it isn't listed here.
     *
     * @var string[]
     */
    protected const GROUP_PERMISSIONS = [
        'startDiscussion',
        'reply',
        'discussion.startWithoutApproval',
        'discussion.replyWithoutApproval',
        // fof/anti-spam (optional): its content filter only scrutinises "fresh" users
        // (few posts or a young account) and holds posts containing non-allowlisted
        // URLs for approval — which bots trip constantly (brand-new accounts that paste
        // source-article links). Anti-spam exempts anyone who can('discussion.hide'), so
        // granting that makes bots staff-exempt from its checks. It does NOT expose any
        // moderation UI to the bots (they never use the web UI); it's purely the bypass.
        // Harmless if fof/anti-spam isn't installed.
        'discussion.hide',
        // fof/terms (optional): lets bots postpone/bypass policy acceptance so the
        // terms group processor doesn't reduce them to guests. Harmless no-op row
        // if fof/terms isn't installed.
        'fof-terms.postpone-policies-accept',
    ];

    /**
     * Abilities that must be granted *per restricted tag* so the bots can see,
     * start discussions in, and reply (without approval) within tags the admin
     * selected. Stored as `tag{id}.{ability}` rows, matching flarum/tags' and
     * flarum/approval's own permission grids. Unrestricted tags fall through to
     * the global permissions above.
     *
     * @var string[]
     */
    protected const TAG_ABILITIES = [
        'viewForum',
        'startDiscussion',
        'discussion.reply',
        'discussion.startWithoutApproval',
        'discussion.replyWithoutApproval',
    ];

    public function __construct(
        protected Settings $settings,
        protected SettingsRepositoryInterface $rawSettings,
        protected AiClient $client,
        protected Cache $cache,
        protected LoggerInterface $log
    ) {
    }

    /**
     * Ensure the bot group exists and that the configured number of bot users
     * have been created. Safe to call on every scheduler tick — it only creates
     * what is missing.
     */
    public function ensure(): void
    {
        $group = $this->group();

        // Reconcile permissions every tick so an existing group (or newly-selected
        // restricted tags) self-heals without recreating anything.
        $this->grantPermissions($group);
        $this->grantTagPermissions($group);

        // Personas are written while this waits, which can outlast the minute between ticks.
        $lock = $this->cache->lock('ianm-ai-chatterbox.personas', 600);

        if (! $lock->get()) {
            return;
        }

        try {
            $this->createMissingBots($group);
            $this->backfillPersonas();
            $this->healTagCoverage();
        } finally {
            $lock->release();
        }
    }

    /**
     * Create bot accounts up to the configured user_count, each with its persona.
     */
    protected function createMissingBots(Group $group): void
    {
        $target = $this->settings->userCount();
        $count = $this->query()->count();

        if ($count >= $target || ! $this->canDesignPersonas()) {
            return;
        }

        $tags = $this->personaTags();

        while ($count < $target) {
            $persona = $this->designPersona($tags->isEmpty() ? null : $tags[$count % $tags->count()]);

            if ($persona === null) {
                return;
            }

            $this->createBot(++$count, $group, $persona);
        }
    }

    /**
     * Aim for MIN_COVER_PER_TAG bots interested in every tag. For a tag short of that
     * (e.g. one enabled after the cast was built), a throttled number of existing bots
     * get a new persona that covers it.
     */
    protected function healTagCoverage(): void
    {
        if (! $this->canDesignPersonas()) {
            return;
        }

        $bots = $this->query()->whereNotNull('ai_persona')->get()->keyBy('id');
        $tags = $this->personaTags();

        // Tag id => ids of the bots that cover it.
        $coverers = [];
        foreach ($tags as $tag) {
            $coverers[$tag->id] = $bots->filter(fn (User $bot) => $this->covers($bot, $tag))->keys()->all();
        }

        $recovered = 0;

        foreach ($tags as $tag) {
            while ($recovered < self::MAX_RECOVER_PER_TICK && count($coverers[$tag->id]) < self::MIN_COVER_PER_TAG) {
                $have = count($coverers[$tag->id]);

                // A bot only moves if each tag it leaves stays at least as well covered as
                // this one becomes. Otherwise, with too few bots to go round, they would be
                // passed back and forth between tags forever.
                $bot = $bots->reject(function (User $bot) use ($coverers, $have) {
                    foreach ($coverers as $ids) {
                        if (in_array($bot->id, $ids, true) && count($ids) < $have + 2) {
                            return true;
                        }
                    }

                    return false;
                })->shuffle()->first();

                if ($bot === null) {
                    break;
                }

                $persona = $this->designPersona($tag);

                if ($persona === null) {
                    return;
                }

                $this->applyPersona($bot, $persona);

                foreach ($tags as $other) {
                    $coverers[$other->id] = array_values(array_diff($coverers[$other->id], [$bot->id]));

                    if ($this->covers($bot, $other)) {
                        $coverers[$other->id][] = $bot->id;
                    }
                }

                $recovered++;
            }
        }
    }

    /**
     * Whether a bot's persona was written for a tag, or happens to share a keyword
     * with it. Keywords alone can't tell: a tag called "General" has none.
     */
    protected function covers(User $bot, Tag $tag): bool
    {
        $persona = $this->personaFor($bot) ?? [];

        return (int) ($persona['covers'] ?? 0) === (int) $tag->id
            || array_intersect(
                $this->keywords($tag->name.' '.$tag->description),
                $this->keywords(($persona['interests'] ?? '').' '.($persona['bio'] ?? ''))
            ) !== [];
    }

    /**
     * False for a while after the model gave an unusable persona, as each tick would
     * otherwise pay for another.
     */
    protected function canDesignPersonas(): bool
    {
        return $this->client->canWrite() && ! $this->cache->has(self::PERSONA_RETRY_KEY);
    }

    /**
     * @return array<string, string>|null Null when the model gave nothing usable.
     *
     * @throws LimitReachedException
     */
    protected function designPersona(?Tag $tag): ?array
    {
        try {
            $persona = $this->client->generatePersona(
                $this->personaTags()->map(fn (Tag $tag) => $this->describe($tag))->all(),
                $this->existingPersonaDescriptors(),
                $tag === null ? '' : $this->describe($tag)
            );
        } catch (LimitReachedException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->log->error('[ai-chatterbox] Writing a persona failed: '.$e->getMessage(), ['exception' => $e]);
            $persona = [];
        }

        if (! $this->personaIsUsable($persona)) {
            $this->cache->put(self::PERSONA_RETRY_KEY, true, self::PERSONA_RETRY_SECONDS);

            return null;
        }

        return $tag === null ? $persona : $persona + ['covers' => (string) $tag->id];
    }

    protected function describe(Tag $tag): string
    {
        $description = trim((string) $tag->description);

        return $description !== '' ? "{$tag->name} ({$description})" : $tag->name;
    }

    /**
     * The enabled tags personas are written from. Everyone can read a member's bio, so
     * tags that not everyone can see are left out (seeing one takes permission for its
     * parent too).
     *
     * @return Collection<int, Tag>
     */
    protected function personaTags(): Collection
    {
        return Tag::query()
            ->with('parent')
            ->whereIn('id', $this->settings->enabledTags())
            ->where('is_restricted', false)
            ->orderBy('id')
            ->get()
            ->reject(fn (Tag $tag) => (bool) $tag->parent?->is_restricted)
            ->values();
    }

    /**
     * Reduce text to lower-cased significant keyword tokens for cheap relevance
     * matching (drops short and generic words). Used to decide, without an API call,
     * whether a persona's interests already cover a tag.
     *
     * @return string[]
     */
    protected function keywords(string $text): array
    {
        $stop = ['the', 'and', 'for', 'with', 'about', 'this', 'that', 'are', 'section',
            'discussions', 'discussion', 'forum', 'general', 'corner', 'talk', 'chat',
            'topic', 'topics', 'more', 'here', 'anything', 'everything', 'stuff'];

        $words = preg_split('/[^a-z0-9]+/i', mb_strtolower($text)) ?: [];

        $words = array_filter($words, function (string $w) use ($stop) {
            return mb_strlen($w) >= 4 && ! in_array($w, $stop, true) && ! ctype_digit($w);
        });

        return array_values(array_unique($words));
    }

    /**
     * Give every bot without a persona one, such as those made by earlier versions.
     */
    protected function backfillPersonas(): void
    {
        if (! $this->canDesignPersonas()) {
            return;
        }

        $missing = $this->query()->whereNull('ai_persona')->get();
        $cursor = $this->query()->whereNotNull('ai_persona')->count();
        $tags = $this->personaTags();

        foreach ($missing as $bot) {
            // Rotating through the tags covers every section evenly.
            $tag = $tags->isEmpty() ? null : $tags[$cursor++ % $tags->count()];

            $persona = $this->designPersona($tag);

            if ($persona === null) {
                return;
            }

            $this->applyPersona($bot, $persona);
        }
    }

    /**
     * Grant the per-tag abilities the bot group needs for each enabled,
     * restricted tag (and its ancestors, since flarum/tags requires the parent's
     * permission too). Unrestricted tags need nothing extra. Idempotent.
     */
    protected function grantTagPermissions(Group $group): void
    {
        $tagIds = $this->settings->enabledTags();

        if (empty($tagIds)) {
            return;
        }

        $tags = Tag::query()->whereIn('id', $tagIds)->get();

        foreach ($tags as $tag) {
            // Walk up the parent chain; a restricted ancestor also needs granting.
            for ($current = $tag; $current !== null; $current = $current->parent) {
                if (! $current->is_restricted) {
                    continue;
                }

                foreach (self::TAG_ABILITIES as $ability) {
                    $this->ensurePermission($group->id, "tag{$current->id}.{$ability}");
                }
            }
        }
    }

    /**
     * All bot users (members of the AI Users group).
     *
     * @return Builder<User>
     */
    public function query(): Builder
    {
        $groupId = $this->groupId();

        return User::whereHas('groups', function ($q) use ($groupId) {
            $q->where('groups.id', $groupId);
        });
    }

    /**
     * Pick a random bot user to act as the actor for a generated action, or null
     * if none exist yet.
     */
    public function randomBot(): ?User
    {
        return $this->query()->inRandomOrder()->first();
    }

    /**
     * Resolve (creating if necessary) the dedicated "AI Users" group.
     */
    public function group(): Group
    {
        $groupId = $this->rawSettings->get(self::GROUP_SETTING);

        if ($groupId && ($group = Group::find($groupId))) {
            return $group;
        }

        $group = new Group();
        $group->name_singular = 'AI User';
        $group->name_plural = 'AI Users';
        $group->color = '#8b5cf6';
        $group->icon = 'fas fa-robot';
        $group->save();

        $this->rawSettings->set(self::GROUP_SETTING, $group->id);

        return $group;
    }

    /**
     * Grant the permissions the bot group needs to create discussions and
     * replies through the API. Idempotent.
     */
    protected function grantPermissions(Group $group): void
    {
        foreach (self::GROUP_PERMISSIONS as $permission) {
            $this->ensurePermission($group->id, $permission);
        }
    }

    /**
     * Grant a single permission to a group if it isn't already granted.
     */
    protected function ensurePermission(int $groupId, string $permission): void
    {
        $exists = Permission::where('group_id', $groupId)
            ->where('permission', $permission)
            ->exists();

        if ($exists) {
            return;
        }

        Permission::unguarded(function () use ($groupId, $permission) {
            Permission::create([
                'group_id' => $groupId,
                'permission' => $permission,
            ]);
        });
    }

    protected function groupId(): ?int
    {
        $id = $this->rawSettings->get(self::GROUP_SETTING);

        return $id ? (int) $id : null;
    }

    /**
     * @param array<string, string> $persona
     */
    protected function createBot(int $index, Group $group, array $persona): User
    {
        $username = $this->resolveUsername($persona['display_name'] ?? '', $index);

        $user = new User();
        $user->username = $username;
        $user->email = "ai-user-{$index}-".Str::lower(Str::random(8)).'@ai-users.invalid';
        $user->password = Str::random(32);
        $user->joined_at = Carbon::now();
        $user->activate(); // marks the email confirmed so the account is usable
        $user->save();

        $user->groups()->sync([$group->id]);

        // Mint a never-expiring developer access token for the bot so it has a
        // real authenticated identity (usable for direct API calls if needed).
        DeveloperAccessToken::generate($user->id);

        $this->applyPersona($user, $persona);

        return $user;
    }

    /**
     * Read a bot's stored persona, or null if it has none / it's unreadable.
     *
     * @return array<string, string>|null
     */
    public function personaFor(User $user): ?array
    {
        $raw = $user->getAttribute('ai_persona');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Persist a persona onto a bot: store the canonical JSON in ai_persona, and —
     * only where the columns exist on this forum — set the display name and bio so
     * the member reads as a real person. Portable: a forum without fof/user-bio (no
     * `bio` column) simply skips the bio.
     *
     * @param array<string, string> $persona
     */
    protected function applyPersona(User $user, array $persona): void
    {
        $user->setAttribute('ai_persona', json_encode($persona));

        // Display name: prefer a unique username derived from the persona. We only
        // rename if we can find a free, valid handle; otherwise keep the current one.
        $displayName = $this->resolveUsername($persona['display_name'] ?? '', null, (int) $user->id);
        if ($displayName !== null && $displayName !== $user->username) {
            $user->username = $displayName;
        }

        // Bio (fof/user-bio) — set only when the column is present.
        if (! empty($persona['bio']) && $this->usersHasColumn('bio')) {
            $user->setAttribute('bio', $persona['bio']);
        }

        $user->save();
    }

    /**
     * A persona is usable only if generation actually produced content — at minimum a
     * display name and some interests. Empty/failed generations are rejected so they
     * aren't persisted as "done".
     *
     * @param array<string, string> $persona
     */
    protected function personaIsUsable(array $persona): bool
    {
        return trim($persona['display_name'] ?? '') !== ''
            && trim($persona['interests'] ?? '') !== '';
    }

    /**
     * Short "name: interests (tone)" descriptors of the existing bot cast, so the
     * model can make each new persona genuinely different — in interests and voice,
     * not just name. Falls back to just the username when a bot has no persona yet.
     *
     * @return string[]
     */
    protected function existingPersonaDescriptors(): array
    {
        return $this->query()->get(['username', 'ai_persona'])
            ->map(function (User $u) {
                $persona = $this->personaFor($u);

                if ($persona === null) {
                    return (string) $u->username;
                }

                $interests = trim((string) ($persona['interests'] ?? ''));
                $tone = trim((string) ($persona['tone'] ?? ''));

                $line = (string) $u->username;
                if ($interests !== '') {
                    $line .= ': '.$interests;
                }
                if ($tone !== '') {
                    $line .= ' ('.$tone.')';
                }

                return $line;
            })
            ->all();
    }

    /**
     * Turn a persona's desired display name into a valid, unique, non-colliding
     * username. Sanitises to what Flarum allows, ensures uniqueness, and falls back
     * to AI_User_{index} when nothing usable remains.
     *
     * @param int|null $index  Sequence number for the AI_User_N fallback.
     * @param int|null $selfId User id to exclude from the collision check (when renaming).
     */
    protected function resolveUsername(string $desired, ?int $index = null, ?int $selfId = null): ?string
    {
        // Flarum usernames allow letters, numbers, underscores and dashes.
        $base = preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($desired)) ?? '';
        $base = trim($base, '_-');

        if ($base === '' || mb_strlen($base) < 3) {
            if ($index === null) {
                return null; // renaming an existing bot and the persona name is unusable
            }
            $base = "AI_User_{$index}";
        }

        $base = mb_substr($base, 0, 30);
        $candidate = $base;
        $suffix = 0;

        while ($this->usernameTaken($candidate, $selfId)) {
            $suffix++;
            $candidate = mb_substr($base, 0, 27).'_'.$suffix;
        }

        return $candidate;
    }

    /**
     * Whether the users table has a given column, checked via the model's own DB
     * connection (no Schema facade, so it works in any context including queued
     * jobs and bootstrapped scripts).
     */
    protected function usersHasColumn(string $column): bool
    {
        return User::query()->getConnection()
            ->getSchemaBuilder()
            ->hasColumn('users', $column);
    }

    protected function usernameTaken(string $username, ?int $selfId): bool
    {
        $query = User::where('username', $username);

        if ($selfId !== null) {
            $query->where('id', '!=', $selfId);
        }

        return $query->exists();
    }
}
