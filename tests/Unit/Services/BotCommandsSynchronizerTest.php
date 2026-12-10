<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\Services\BotCommandsSynchronizer;
use Tests\TestCase;

class BotCommandsSynchronizerTest extends TestCase
{
    private MockInterface $rules;

    private MockInterface $telegram;

    private BotCommandsSynchronizer $synchronizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rules = Mockery::mock(RoutingRuleRepositoryInterface::class);
        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->synchronizer = new BotCommandsSynchronizer($this->rules, $this->telegram);

        $this->telegram->shouldReceive('deleteMyCommands')->andReturn(true)->byDefault();
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Глобальные правила → команды в меню по умолчанию, описание = название правила.
     */
    public function test_sets_default_commands_from_rules(): void
    {
        $this->rules->shouldReceive('getActiveRules')->once()->andReturn([
            $this->makeRule(1, '/task', 'Задача — выбор колонки'),
            $this->makeRule(2, '/bug', 'Баг на сайте'),
            $this->makeRule(3, null, 'Без команды'),
        ]);

        $this->telegram->shouldReceive('setMyCommands')->once()->with([
            ['command' => 'task', 'description' => 'Задача — выбор колонки'],
            ['command' => 'bug', 'description' => 'Баг на сайте'],
        ], null)->andReturn(true);

        $this->assertSame(1, $this->synchronizer->sync());
    }

    /**
     * Правила конкретного чата → отдельное меню этого чата (с глобальными командами).
     */
    public function test_sets_chat_commands_including_global_ones(): void
    {
        $this->rules->shouldReceive('getActiveRules')->once()->andReturn([
            $this->makeRule(1, '/backlog', 'В бэклог', chatId: -100500),
            $this->makeRule(2, '/bug', 'Баг на сайте'),
        ]);

        $this->telegram->shouldReceive('setMyCommands')->once()->with([
            ['command' => 'bug', 'description' => 'Баг на сайте'],
        ], null)->andReturn(true);

        $this->telegram->shouldReceive('setMyCommands')->once()->with([
            ['command' => 'backlog', 'description' => 'В бэклог'],
            ['command' => 'bug', 'description' => 'Баг на сайте'],
        ], '-100500')->andReturn(true);

        $this->assertSame(2, $this->synchronizer->sync());
    }

    /**
     * Дубли команд схлопываются (берётся правило с большим приоритетом — оно первое),
     * невалидные для Telegram команды пропускаются, суффикс @bot и регистр нормализуются.
     */
    public function test_skips_duplicates_and_invalid_commands(): void
    {
        $this->rules->shouldReceive('getActiveRules')->once()->andReturn([
            $this->makeRule(1, '/Task@itsell_bot', 'Задача'),
            $this->makeRule(2, '/task', 'Задача (дубль)'),
            $this->makeRule(3, '/задача', 'Кириллица'),
            $this->makeRule(4, '/'.str_repeat('a', 33), 'Слишком длинная'),
            $this->makeRule(5, '/idea', ''),
        ]);

        $this->telegram->shouldReceive('setMyCommands')->once()->with([
            ['command' => 'task', 'description' => 'Задача'],
            ['command' => 'idea', 'description' => 'Backlog'],
        ], null)->andReturn(true);

        $this->synchronizer->sync();
    }

    /**
     * Меню, заданные вручную для групп/личек/админов, перекрывают меню по умолчанию —
     * синхронизация их удаляет, чтобы везде действовало меню из правил.
     */
    public function test_clears_broad_scopes_that_override_default_menu(): void
    {
        $this->rules->shouldReceive('getActiveRules')->once()->andReturn([
            $this->makeRule(1, '/task', 'Задача'),
        ]);

        $this->telegram->shouldReceive('setMyCommands')->once()->andReturn(true);

        foreach (['all_private_chats', 'all_group_chats', 'all_chat_administrators'] as $scope) {
            $this->telegram->shouldReceive('deleteMyCommands')->once()->with($scope)->andReturn(true);
        }

        $this->synchronizer->sync();
    }

    private function makeRule(int $id, ?string $command, string $name, ?int $chatId = null): RoutingRuleData
    {
        return new RoutingRuleData(
            id: $id,
            chatId: $chatId,
            chatType: null,
            command: $command,
            hasPhoto: null,
            isForwarded: null,
            trelloListId: 'list-1',
            listName: 'Backlog',
            labelIds: [],
            memberIds: [],
            cardTitleTemplate: '{{text_preview}}',
            cardDescriptionTemplate: '{{text}}',
            priority: 0,
            name: $name,
        );
    }
}
