<?php

declare(strict_types=1);

namespace Tests\Unit\CallbackHandlers;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\CallbackHandlers\PickMembersDoneHandler;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\DTOs\TrelloListOption;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;
use TelegramBot\Services\TelegramUpdateProcessor;
use Tests\TestCase;

class PickMembersDoneHandlerTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $authorizer;

    private MockInterface $ruleRepository;

    private MockInterface $members;

    private MockInterface $processor;

    private MemberPickSessionStore $sessions;

    private PickMembersDoneHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->authorizer = Mockery::mock(PickerAuthorizer::class);
        $this->ruleRepository = Mockery::mock(RoutingRuleRepositoryInterface::class);
        $this->members = Mockery::mock(TrelloMemberRepositoryInterface::class);
        $this->processor = Mockery::mock(TelegramUpdateProcessor::class);
        $this->sessions = new MemberPickSessionStore;

        $this->handler = new PickMembersDoneHandler(
            $this->telegram,
            $this->authorizer,
            $this->sessions,
            $this->ruleRepository,
            $this->members,
            $this->processor,
        );
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Создаёт карточку в выбранной колонке: участники правила + выбранные, без дублей.
     */
    public function test_creates_card_with_rule_and_selected_members(): void
    {
        $this->sessions->put(10, new MemberPickSession(5, 4, [1, 2]));
        $this->authorizer->shouldReceive('isAuthor')->once()->andReturn(true);
        $this->ruleRepository->shouldReceive('getRuleById')->with(5)->andReturn($this->makeRule());
        $this->members->shouldReceive('findTrelloIds')->with([1, 2])->andReturn(['t-1', 't-fixed']);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', Mockery::any());
        $this->telegram->shouldReceive('deleteMessage')->once()->with('100', 42);
        $this->processor->shouldReceive('processWithRule')
            ->once()
            ->withArgs(fn (int $id, RoutingRuleData $rule) => $id === 10
                && $rule->memberIds === ['t-fixed', 't-1']
                && $rule->trelloListId === 'list-progress');

        $this->handler->handle($this->makeDto(), '10');

        $this->assertNull($this->sessions->get(10));
    }

    /**
     * Без выбора колонки (listOptionId = null) карточка создаётся в колонке правила.
     */
    public function test_creates_card_with_no_selection_in_default_list(): void
    {
        $this->sessions->put(10, new MemberPickSession(5, null, []));
        $this->authorizer->shouldReceive('isAuthor')->andReturn(true);
        $this->ruleRepository->shouldReceive('getRuleById')->andReturn($this->makeRule());
        $this->members->shouldReceive('findTrelloIds')->with([])->andReturn([]);
        $this->telegram->shouldReceive('answerCallbackQuery');
        $this->telegram->shouldReceive('deleteMessage');
        $this->processor->shouldReceive('processWithRule')
            ->once()
            ->withArgs(fn (int $id, RoutingRuleData $rule) => $rule->memberIds === ['t-fixed'] && $rule->trelloListId === 'list-backlog');

        $this->handler->handle($this->makeDto(), '10');
    }

    public function test_non_author_is_rejected(): void
    {
        $this->sessions->put(10, new MemberPickSession(5, null, []));
        $this->authorizer->shouldReceive('isAuthor')->andReturn(false);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '⛔ Только автор сообщения может это делать');
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeDto(), '10');

        $this->assertNotNull($this->sessions->get(10));
    }

    public function test_expired_session_does_not_create_card(): void
    {
        $this->authorizer->shouldReceive('isAuthor')->andReturn(true);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌ Выбор устарел, отправьте команду заново');
        $this->telegram->shouldReceive('removeInlineKeyboard')->once();
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeDto(), '10');
    }

    private function makeDto(): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO('cq-1', '100', 42, 'pick_members_done:10', 'ru', 555);
    }

    private function makeRule(): RoutingRuleData
    {
        return new RoutingRuleData(
            5, null, null, '/task', null, null, 'list-backlog', 'Backlog', [], ['t-fixed'], 't', 'd', 0,
            pickerLists: [
                new TrelloListOption(3, 'list-backlog', 'Backlog'),
                new TrelloListOption(4, 'list-progress', 'In progress'),
            ],
            askMembers: true,
        );
    }
}
