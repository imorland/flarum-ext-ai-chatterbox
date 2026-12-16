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

use Carbon\Carbon;
use Flarum\Ai\Testing\InteractsWithAi;
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Notification\Notification;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use IanM\AIChatterbox\Agents\MemberMatcher;
use IanM\AIChatterbox\Agents\MemberWriter;
use IanM\AIChatterbox\Agents\NewsRouter;
use IanM\AIChatterbox\Agents\PersonaDesigner;
use IanM\AIChatterbox\Agents\ReplyGate;
use IanM\AIChatterbox\AiClient;
use IanM\AIChatterbox\BotUserManager;
use IanM\AIChatterbox\Console\TickCommand;
use IanM\AIChatterbox\FeedReader;
use IanM\AIChatterbox\Jobs\GenerateDiscussionJob;
use IanM\AIChatterbox\Jobs\GenerateReplyJob;
use IanM\AIChatterbox\Settings;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

class AiFeaturesTest extends TestCase
{
    use InteractsWithAi;

    private const PERSONA = ['display_name' => 'coffee_nerd', 'bio' => 'Barista by day.', 'tone' => 'warm', 'interests' => 'coffee', 'quirks' => 'puns'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-ai', 'flarum-tags', 'flarum-likes', 'ianm-ai-chatterbox');

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 1, 'name' => 'Coffee', 'slug' => 'coffee', 'description' => 'All about coffee', 'position' => 0],
            ],
            Group::class => [
                ['id' => 50, 'name_singular' => 'AI User', 'name_plural' => 'AI Users'],
            ],
            User::class => [
                ['id' => 10, 'username' => 'botty', 'email' => 'bot@machine.local', 'is_email_confirmed' => 1, 'ai_persona' => json_encode(self::PERSONA)],
            ],
            'group_user' => [
                ['user_id' => 10, 'group_id' => 50],
            ],
            'group_permission' => [
                ['group_id' => 50, 'permission' => 'startDiscussion'],
                ['group_id' => 50, 'permission' => 'discussion.reply'],
            ],
        ]);

        $this->setting('ianm-ai-chatterbox.group_id', 50);
        $this->setting('ianm-ai-chatterbox.enabled', true);
        $this->setting('ianm-ai-chatterbox.user_count', 1);
        $this->setting('ianm-ai-chatterbox.enabled_tags', '[1]');
        $this->setting('ianm-ai-chatterbox.news_share', 0);
        $this->setting('ianm-ai-chatterbox.active_start', '00:00');
        $this->setting('ianm-ai-chatterbox.active_end', '00:00');
        $this->setting('ianm-ai-chatterbox.feed_urls', '');
        $this->setting('ianm-ai-chatterbox.delay_min', 0);
        $this->setting('ianm-ai-chatterbox.delay_max', 0);
    }

    private function turnOn(string ...$features): void
    {
        $this->aiConnection();

        foreach ($features as $feature) {
            $this->enableAiFeature($feature);
        }
    }

    private function unansweredThread(): void
    {
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'Best beans?', 'created_at' => Carbon::now()->subHour(), 'last_posted_at' => Carbon::now()->subHour(), 'user_id' => 1, 'last_posted_user_id' => 1, 'first_post_id' => 1, 'last_post_number' => 1, 'comment_count' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Which beans?</p></t>', 'number' => 1, 'created_at' => Carbon::now()->subHour()],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function usage(string $feature): array
    {
        return [
            'feature' => $feature,
            'actor' => 'system',
            'connection' => 'test',
            'driver' => 'anthropic',
            'kind' => 'text',
            'input_tokens' => 100,
            'created_at' => Carbon::now(),
        ];
    }

    private function client(): AiClient
    {
        return $this->app()->getContainer()->make(AiClient::class);
    }

    private function runJob(object $job): void
    {
        $this->app()->getContainer()->call([$job, 'handle']);
    }

    #[Test]
    public function it_works_once_the_writing_feature_is_on()
    {
        $this->turnOn(AiClient::WRITING);

        $this->assertTrue($this->app()->getContainer()->make(Settings::class)->isOperable());
    }

    #[Test]
    #[DataProvider('incompleteSetups')]
    public function it_does_nothing_until_it_is_set_up(string $setting, mixed $value)
    {
        $this->turnOn(AiClient::WRITING);
        $this->setting('ianm-ai-chatterbox.'.$setting, $value);

        $this->assertFalse($this->app()->getContainer()->make(Settings::class)->isOperable());
    }

    public static function incompleteSetups(): array
    {
        return [
            'switched off' => ['enabled', false],
            'no AI users' => ['user_count', 0],
            'no tags' => ['enabled_tags', '[]'],
        ];
    }

    #[Test]
    public function it_does_nothing_while_the_writing_feature_is_off()
    {
        $this->turnOn(AiClient::DECISIONS);

        $this->assertFalse($this->app()->getContainer()->make(Settings::class)->isOperable());
    }

    #[Test]
    public function it_does_nothing_without_a_connection()
    {
        $this->enableAiFeature(AiClient::WRITING);

        $this->assertFalse($this->app()->getContainer()->make(Settings::class)->isOperable());
    }

    #[Test]
    public function it_posts_a_discussion_in_the_members_voice()
    {
        $this->turnOn(AiClient::WRITING);
        $this->app();
        MemberWriter::fake(["Cold brew is overrated\n\nThere, I said it."]);

        $this->runJob(new GenerateDiscussionJob());

        $discussion = Discussion::query()->sole();

        $this->assertSame('Cold brew is overrated', $discussion->title);
        $this->assertSame(10, $discussion->user_id);
        $this->assertSame('There, I said it.', $discussion->firstPost->content);
        $this->assertSame([1], $discussion->tags->pluck('id')->all());
        MemberWriter::assertPrompted(fn ($prompt) => str_contains($prompt->agent->instructions(), 'coffee_nerd'));
    }

    /**
     * @return array<string, array{?int, string[]}>
     */
    public static function titlesTheReadersCanSee(): array
    {
        return [
            'in an open tag' => [1, ['OPEN', 'UNTAGGED']],
            'in a restricted tag, which some can read without the open ones' => [2, ['STAFF']],
            'before a tag is chosen' => [null, ['OPEN', 'UNTAGGED']],
        ];
    }

    /**
     * @param string[] $expected
     */
    #[Test]
    #[DataProvider('titlesTheReadersCanSee')]
    public function a_new_discussion_is_only_written_from_titles_its_readers_can_see(?int $tagId, array $expected)
    {
        $this->turnOn(AiClient::WRITING);
        $this->setting('ianm-ai-chatterbox.enabled_tags', '[1,2]');

        $permissions = array_map(fn (string $permission) => ['group_id' => 50, 'permission' => $permission], ['tag2.viewForum', 'tag2.startDiscussion', 'tag4.viewForum']);
        $discussions = ['OPEN' => [1], 'UNTAGGED' => [], 'STAFF' => [2], 'SUBTAG' => [2, 3], 'OTHER-STAFF' => [4], 'OPEN-AND-OTHER-STAFF' => [1, 4], 'ONLY-SUBTAG' => [3], 'PRIVATE' => [1], 'PRIVATE-STAFF' => [2], 'HIDDEN' => [1], 'EMPTY' => [1]];
        $rows = $tags = [];

        foreach (array_keys($discussions) as $i => $title) {
            $rows[] = ['id' => $i + 1, 'title' => "Title $title.", 'created_at' => Carbon::now()->subHour(), 'user_id' => 10, 'comment_count' => (int) ($title !== 'EMPTY'), 'is_private' => (int) str_starts_with($title, 'PRIVATE'), 'hidden_at' => $title === 'HIDDEN' ? Carbon::now() : null];

            foreach ($discussions[$title] as $id) {
                $tags[] = ['discussion_id' => $i + 1, 'tag_id' => $id];
            }
        }

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 2, 'name' => 'Staff', 'slug' => 'staff', 'position' => 1, 'is_restricted' => 1],
                ['id' => 3, 'name' => 'Rota', 'slug' => 'rota', 'position' => 0, 'parent_id' => 2, 'is_restricted' => 0],
                ['id' => 4, 'name' => 'Board', 'slug' => 'board', 'position' => 2, 'is_restricted' => 1],
            ],
            Discussion::class => $rows,
            'discussion_tag' => $tags,
            'group_permission' => $permissions,
        ]);
        $this->app();

        $bots = $this->app()->getContainer()->make(BotUserManager::class);
        $shareableTitles = new ReflectionMethod(GenerateDiscussionJob::class, 'shareableTitles');
        $titles = $shareableTitles->invoke(new GenerateDiscussionJob(), $bots->randomBot(), $tagId === null ? null : Tag::query()->find($tagId));

        $this->assertEqualsCanonicalizing(array_map(fn (string $title) => "Title $title.", $expected), $titles);
    }

    #[Test]
    public function titles_reach_the_model_as_data_and_private_ones_not_at_all()
    {
        $this->turnOn(AiClient::WRITING);
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'An open title', 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 1],
                ['id' => 2, 'title' => 'A secret title', 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 1, 'is_private' => 1],
            ],
        ]);
        $this->app();
        MemberWriter::fake(["Cold brew is overrated\n\nThere, I said it."]);

        $this->runJob(new GenerateDiscussionJob());

        MemberWriter::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'An open title')
            && ! str_contains($prompt->agent->instructions(), 'An open title')
            && ! str_contains($prompt->prompt.$prompt->agent->instructions(), 'A secret title'));
    }

    #[Test]
    public function news_is_routed_without_private_titles()
    {
        $this->turnOn(AiClient::WRITING, AiClient::DECISIONS);
        $this->setting('ianm-ai-chatterbox.news_share', 1);
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'An open title', 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 1],
                ['id' => 2, 'title' => 'A secret title', 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 1, 'is_private' => 1],
            ],
        ]);
        $feeds = $this->createStub(FeedReader::class);
        $feeds->method('shortlistItems')->willReturn([['title' => 'Bean prices up', 'summary' => '', 'link' => '']]);
        $this->app()->getContainer()->instance(FeedReader::class, $feeds);
        NewsRouter::fake([['tagId' => 1, 'itemIndex' => 0]]);
        MemberWriter::fake(["Beans cost how much?\n\nOuch."]);

        $this->runJob(new GenerateDiscussionJob());

        NewsRouter::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'An open title') && ! str_contains($prompt->prompt, 'A secret title'));
    }

    #[Test]
    public function a_mention_stays_unread_when_its_reply_fails()
    {
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $this->mention();
        $this->app();
        MemberWriter::fake(fn () => throw new RuntimeException('The provider is down.'));

        try {
            $this->tick();
            $this->fail('The sync queue should pass on the error.');
        } catch (RuntimeException $e) {
            $this->assertSame('The provider is down.', $e->getMessage());
        }

        $this->assertNull(Notification::query()->find(1)->read_at);
    }

    #[Test]
    public function it_posts_nothing_when_nothing_was_written()
    {
        $this->turnOn(AiClient::WRITING);
        $this->app();
        MemberWriter::fake(['']);

        $this->runJob(new GenerateDiscussionJob());

        $this->assertSame(0, Discussion::query()->count());
    }

    private function writingLimitUsedUp(): void
    {
        $this->aiConnection();
        $this->enableAiFeature(AiClient::WRITING, ['daily_tokens' => 100]);
        $this->prepareDatabase(['ai_usage' => [$this->usage(AiClient::WRITING)]]);
    }

    private function bots(int ...$ids): void
    {
        $this->prepareDatabase([
            User::class => array_map(fn (int $id) => ['id' => $id, 'username' => "bot$id", 'email' => "bot$id@machine.local", 'is_email_confirmed' => 1, 'ai_persona' => json_encode(self::PERSONA)], $ids),
            'group_user' => array_map(fn (int $id) => ['user_id' => $id, 'group_id' => 50], $ids),
        ]);
    }

    #[Test]
    public function a_used_up_writing_limit_stops_everything_until_the_admin_raises_it()
    {
        $this->writingLimitUsedUp();
        $this->enableAiFeature(AiClient::DECISIONS);
        $this->unansweredThread();
        $this->app();
        MemberWriter::fake(["Title\n\nBody"]);
        MemberMatcher::fake([['memberIds' => [10]]]);

        $this->assertFalse($this->client()->writingPaused());

        $this->runJob(new GenerateDiscussionJob());

        $this->assertSame(1, Discussion::query()->count());
        $this->assertTrue($this->client()->writingPaused());

        $this->runJob(new GenerateReplyJob());

        MemberMatcher::assertNeverPrompted();

        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('flarum-ai.features', json_encode([AiClient::WRITING => ['enabled' => true]]));

        $this->assertFalse($this->client()->writingPaused());
    }

    #[Test]
    public function no_nameless_account_is_created_once_the_writing_limit_is_used_up()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 2);
        $this->writingLimitUsedUp();
        $users = $this->app()->getContainer()->make(User::class)->newQuery()->count();
        PersonaDesigner::fake([self::PERSONA]);

        $tester = $this->tick();

        $this->assertStringContainsString('token limit', $tester->getDisplay());
        $this->assertSame($users, User::query()->count());
    }

    #[Test]
    public function mentions_stay_unread_while_the_writing_limit_is_used_up()
    {
        $this->writingLimitUsedUp();
        $this->unansweredThread();
        $this->mention();
        $this->app();
        MemberWriter::fake(["Title\n\nBody"]);
        $this->runJob(new GenerateDiscussionJob());

        $this->tick();

        $this->assertNull(Notification::query()->find(1)->read_at);
    }

    #[Test]
    public function a_mention_whose_reply_hits_the_limit_is_unread_again()
    {
        $this->writingLimitUsedUp();
        $this->unansweredThread();
        $this->mention();
        $this->app();
        MemberWriter::fake(['Hello']);

        // The sync queue runs the reply inside the tick.
        $this->assertStringNotContainsString('token limit', $this->tick()->getDisplay());

        $this->assertTrue($this->client()->writingPaused());
        $this->assertNull(Notification::query()->find(1)->read_at);
    }

    #[Test]
    public function a_mention_is_answered_once_and_marked_read()
    {
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $this->mention();
        $this->app();
        MemberWriter::fake(['Ethiopian, every time.']);

        $this->tick();
        $this->tick();

        $this->assertNotNull(Notification::query()->find(1)->read_at);
        $this->assertSame(1, Post::query()->where('discussion_id', 1)->where('user_id', 10)->count());
    }

    #[Test]
    public function switching_the_default_connection_ends_the_pause()
    {
        $this->writingLimitUsedUp();
        $this->app();
        MemberWriter::fake(["Title\n\nBody"]);
        $this->runJob(new GenerateDiscussionJob());

        $this->assertTrue($this->client()->writingPaused());

        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('flarum-ai.default_connection', 'other');

        $this->assertFalse($this->client()->writingPaused());
    }

    private function mention(): void
    {
        $this->setting('ianm-ai-chatterbox.frequency', 0);
        $this->prepareDatabase([
            Notification::class => [
                ['id' => 1, 'user_id' => 10, 'from_user_id' => 1, 'type' => 'userMentioned', 'subject_id' => 1, 'created_at' => Carbon::now(), 'read_at' => null, 'is_deleted' => 0],
            ],
        ]);
    }

    private function tick(): CommandTester
    {
        $command = $this->app()->getContainer()->make(TickCommand::class);
        $command->setLaravel($this->app()->getContainer());
        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }

    /**
     * Through the real gateway, for what only a provider's answer can show.
     */
    private function providerAnswers(string $content, string $finishReason = 'stop'): void
    {
        $this->aiConnection('test', ['driver' => 'openai-compatible', 'model' => 'small']);
        $this->enableAiFeature(AiClient::WRITING);
        $this->enableAiFeature(AiClient::DECISIONS);
        $this->app();

        Http::fake(['ai.test/*' => Http::response([
            'id' => '1', 'object' => 'chat.completion', 'model' => 'small',
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => $finishReason]],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2],
        ])]);
    }

    #[Test]
    #[DataProvider('gateAnswers')]
    public function the_reply_gate_only_opens_for_a_clear_yes(string $content, bool $expected)
    {
        $this->providerAnswers($content);

        $this->assertSame($expected, $this->client()->shouldReply('Best beans?', 'context'));
    }

    public static function gateAnswers(): array
    {
        return [
            'yes' => ['{"reply": true}', true],
            'yes, in a sentence' => ['Sure: {"reply": true} I think.', true],
            'no' => ['{"reply": false}', false],
            'not a boolean' => ['{"reply": "true"}', false],
            'something else' => ['{"foo": 1}', false],
            'no JSON' => ['maybe?', false],
        ];
    }

    #[Test]
    #[TestWith(['length'])]
    #[TestWith(['content_filter'])]
    public function a_reply_that_was_cut_off_is_not_posted(string $finishReason)
    {
        $this->providerAnswers('Honestly, I have always thought that the', $finishReason);

        $this->assertNull($this->client()->generateDiscussion('Coffee'));
        $this->assertSame('', $this->client()->generateReply('Best beans?', 'context'));
    }

    #[Test]
    public function the_last_poster_is_not_chosen_to_reply_with_the_decisions_off()
    {
        $this->bots(11);
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $this->app();
        $discussion = Discussion::query()->find(1);
        $discussion->last_posted_user_id = 10;

        $choose = new ReflectionMethod(GenerateReplyJob::class, 'chooseActorForThread');
        $bots = $this->app()->getContainer()->make(BotUserManager::class);

        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(11, $choose->invoke(new GenerateReplyJob(), $discussion, $bots, $this->client())->id);
        }
    }

    #[Test]
    public function it_answers_an_unanswered_discussion_with_the_decisions_off()
    {
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $this->app();
        MemberWriter::fake(['Ethiopian, every time.']);
        MemberMatcher::fake([['memberIds' => [10]]]);

        $this->runJob(new GenerateReplyJob());

        $reply = Post::query()->where('discussion_id', 1)->where('number', '>', 1)->sole();

        $this->assertSame(10, $reply->user_id);
        $this->assertStringContainsString('Ethiopian, every time.', $reply->content);
        MemberMatcher::assertNeverPrompted();
    }

    #[Test]
    public function it_matches_a_member_to_the_discussion_with_the_decisions_on()
    {
        $this->bots(11, 12, 13, 14, 15, 16);
        $this->turnOn(AiClient::WRITING, AiClient::DECISIONS);
        $this->unansweredThread();
        $this->app();
        MemberWriter::fake(['Ethiopian, every time.']);
        MemberMatcher::fake([['memberIds' => [14]]]);

        $this->runJob(new GenerateReplyJob());

        $this->assertSame(1, Post::query()->where('discussion_id', 1)->where('user_id', 14)->count());
        MemberMatcher::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Best beans?'));
    }

    #[Test]
    public function the_reply_gate_follows_the_answer()
    {
        $this->turnOn(AiClient::DECISIONS);
        $this->app();
        ReplyGate::fake([['reply' => true], ['reply' => false]]);

        $this->assertTrue($this->client()->shouldReply('Best beans?', 'context', self::PERSONA));
        $this->assertFalse($this->client()->shouldReply('Best beans?', 'context', self::PERSONA));
        ReplyGate::assertPrompted(fn ($prompt) => str_contains($prompt->agent->instructions(), 'coffee_nerd'));
    }

    #[Test]
    public function the_reply_gate_is_open_while_the_decisions_are_off()
    {
        $this->aiConnection();
        $this->app();
        ReplyGate::fake([['reply' => true]]);

        $this->assertTrue($this->client()->shouldReply('Best beans?', 'context'));
        ReplyGate::assertNeverPrompted();
    }

    #[Test]
    public function the_reply_gate_is_shut_once_the_token_limit_is_used_up()
    {
        $this->aiConnection();
        $this->enableAiFeature(AiClient::DECISIONS, ['daily_tokens' => 100]);
        $this->prepareDatabase(['ai_usage' => [$this->usage(AiClient::DECISIONS)]]);
        $this->app();
        ReplyGate::fake([['reply' => true]]);

        $this->assertFalse($this->client()->shouldReply('Best beans?', 'context'));
    }

    #[Test]
    public function news_is_routed_by_the_decisions_feature()
    {
        $this->turnOn(AiClient::DECISIONS);
        $this->app();
        NewsRouter::fake([['tagId' => 1, 'itemIndex' => 0], ['tagId' => null, 'itemIndex' => null]]);

        $items = [['title' => 'Bean prices up', 'summary' => '', 'link' => '']];
        $tags = [['id' => 1, 'name' => 'Coffee', 'description' => '']];

        $this->assertSame(['tagId' => 1, 'itemIndex' => 0], $this->client()->classifyItemToTag($items, $tags));
        $this->assertNull($this->client()->classifyItemToTag($items, $tags));
    }

    #[Test]
    public function a_new_member_gets_a_generated_persona()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 2);
        $this->turnOn(AiClient::WRITING);
        $this->app();
        PersonaDesigner::fake([['display_name' => 'latte_artist'] + self::PERSONA]);

        $this->app()->getContainer()->make(BotUserManager::class)->ensure();

        $user = User::query()->where('username', 'latte_artist')->sole();

        $this->assertSame('coffee', json_decode($user->ai_persona, true)['interests']);
    }

    /**
     * @param array<string, string> $persona
     */
    private function countPersonas(int $ticks, array $persona = self::PERSONA): int
    {
        $this->turnOn(AiClient::WRITING);
        $this->app();
        $written = 0;
        PersonaDesigner::fake(function () use (&$written, $persona) {
            $written++;

            return $persona;
        });

        for ($i = 0; $i < $ticks; $i++) {
            $this->app()->getContainer()->make(BotUserManager::class)->ensure();
        }

        return $written;
    }

    /**
     * @param array<int, string> $interests By bot id.
     */
    private function cast(array $interests, string $newTag): void
    {
        $users = $groups = [];

        foreach ($interests as $id => $interest) {
            $users[] = ['id' => $id, 'username' => "bot$id", 'email' => "bot$id@machine.local", 'is_email_confirmed' => 1, 'ai_persona' => json_encode(['interests' => $interest, 'bio' => ''] + self::PERSONA)];
            $groups[] = ['user_id' => $id, 'group_id' => 50];
        }

        $this->setting('ianm-ai-chatterbox.user_count', count($interests) + 1);
        $this->setting('ianm-ai-chatterbox.enabled_tags', '[1,2]');
        $this->prepareDatabase([
            Tag::class => [['id' => 2, 'name' => $newTag, 'slug' => 'new', 'position' => 1]],
            User::class => $users,
            'group_user' => $groups,
        ]);
    }

    #[Test]
    public function a_tag_without_keywords_is_covered_once_and_for_all()
    {
        $this->cast([11 => 'coffee', 12 => 'coffee', 13 => 'coffee'], 'General');

        $this->assertSame(2, $this->countPersonas(5, ['interests' => 'sailing', 'bio' => ''] + self::PERSONA));
    }

    #[Test]
    public function too_few_members_are_not_passed_back_and_forth_between_tags()
    {
        $this->cast([11 => 'coffee', 12 => 'teapots'], 'Teapots');

        $this->assertSame(0, $this->countPersonas(5));
    }

    #[Test]
    public function an_unusable_persona_is_not_retried_every_minute()
    {
        $this->cast([11 => 'coffee', 12 => 'coffee', 13 => 'coffee'], 'General');

        $this->assertSame(1, $this->countPersonas(5, ['display_name' => ''] + self::PERSONA));
    }

    #[Test]
    public function personas_are_not_written_from_tags_only_some_can_see()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 4);
        $this->setting('ianm-ai-chatterbox.enabled_tags', '[1,2,3]');
        $this->prepareDatabase([
            Tag::class => [
                ['id' => 2, 'name' => 'Takeover', 'slug' => 'takeover', 'position' => 1, 'is_restricted' => 1],
                ['id' => 3, 'name' => 'Layoffs', 'slug' => 'layoffs', 'position' => 0, 'parent_id' => 2, 'is_restricted' => 0],
            ],
            User::class => [
                ['id' => 11, 'username' => 'AI_User_2', 'email' => 'bot2@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [['user_id' => 11, 'group_id' => 50]],
        ]);
        $this->turnOn(AiClient::WRITING);
        $this->app();
        PersonaDesigner::fake(fn () => self::PERSONA);

        $this->app()->getContainer()->make(BotUserManager::class)->ensure();

        PersonaDesigner::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Coffee'));
        PersonaDesigner::assertNotPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Takeover') || str_contains($prompt->prompt, 'Layoffs'));
    }

    #[Test]
    public function no_nameless_accounts_are_created_after_an_unusable_persona()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 4);

        $this->assertSame(1, $this->countPersonas(2, ['display_name' => ''] + self::PERSONA));
        $this->assertSame(1, $this->app()->getContainer()->make(BotUserManager::class)->query()->count());
    }

    #[Test]
    public function mentions_are_answered_while_personas_fail()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 2);
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $this->mention();
        $this->app();
        PersonaDesigner::fake(fn () => throw new RuntimeException('Schemas are not supported.'));
        MemberWriter::fake(['Try the Ethiopian ones.']);

        $this->tick();

        $this->assertSame(1, Post::query()->where('user_id', 10)->count());
    }

    #[Test]
    public function one_persona_pass_runs_at_a_time()
    {
        $this->setting('ianm-ai-chatterbox.user_count', 2);
        $this->prepareDatabase([
            User::class => [['id' => 11, 'username' => 'AI_User_2', 'email' => 'bot2@machine.local', 'is_email_confirmed' => 1]],
            'group_user' => [['user_id' => 11, 'group_id' => 50]],
        ]);
        $this->turnOn(AiClient::WRITING);
        $this->app();
        $bots = $this->app()->getContainer()->make(BotUserManager::class);
        $written = 0;
        PersonaDesigner::fake(function () use ($bots, &$written) {
            // The next tick, while this one still waits for the model.
            if (++$written === 1) {
                $bots->ensure();
            }

            return self::PERSONA;
        });

        $bots->ensure();

        $this->assertSame(1, $written);
    }

    #[Test]
    #[TestWith([10, true])]
    #[TestWith([120, false])]
    public function a_mention_whose_job_fails_is_retried_for_an_hour(int $minutesOld, bool $unread)
    {
        $this->unansweredThread();
        $this->mention();
        $this->app();
        Notification::query()->whereKey(1)->update(['created_at' => Carbon::now()->subMinutes($minutesOld), 'read_at' => Carbon::now()]);

        // As a queue worker calls it, long after the job was dispatched.
        (new GenerateReplyJob(10, 1, 1, 1))->failed(new RuntimeException());

        $this->assertSame($unread, Notification::query()->find(1)->read_at === null);
    }

    #[Test]
    public function long_posts_are_shortened_for_the_model()
    {
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $posts = [];

        foreach (range(2, 13) as $number) {
            $posts[] = ['id' => $number, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Start '.$number.'. '.str_repeat('ü', 50000).' Which grinder, '.$number.'?</p></t>', 'number' => $number, 'created_at' => Carbon::now()->subMinutes(30 - $number)];
        }

        $this->prepareDatabase([Post::class => $posts]);
        $this->app();
        MemberWriter::fake(['A burr one.']);

        $this->runJob(new GenerateReplyJob(10, 1, 13));

        MemberWriter::assertPrompted(fn ($prompt) => mb_strlen($prompt->prompt) < 35000
            && mb_check_encoding($prompt->prompt, 'UTF-8')
            && collect(range(2, 13))->every(fn (int $number) => str_contains($prompt->prompt, "Start $number.") && str_contains($prompt->prompt, "Which grinder, $number?")));
    }

    #[Test]
    public function a_question_in_the_middle_of_a_long_post_reaches_the_model()
    {
        $this->turnOn(AiClient::WRITING);
        $this->unansweredThread();
        $text = str_repeat('Beans. ', 500).'@botty, which grinder? '.str_repeat('Beans. ', 500);
        $this->prepareDatabase([Post::class => [
            ['id' => 2, 'discussion_id' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => "<t><p>{$text}Yes?</p></t>", 'number' => 2, 'created_at' => Carbon::now()],
        ]]);
        $this->app();
        MemberWriter::fake(['Yes.']);

        $this->runJob(new GenerateReplyJob(10, 1, 2));

        MemberWriter::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, "{$text}Yes?"));
    }
}
