<?php

declare(strict_types=1);

namespace Tests\Unit\CallbackHandlers;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\CallbackHandlers\PickListHandler;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\DTOs\TrelloListOption;
use TelegramBot\Services\MemberPickerService;
use TelegramBot\Services\PickerAuthorizer;
use TelegramBot\Services\TelegramUpdateProcessor;
use Tests\TestCase;

class PickListHandlerTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $processor;

    private MockInterface $ruleRepository;

    private MockInterface $authorizer;

    private MockInterface $memberPicker;

    private PickListHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->processor = Mockery::mock(TelegramUpdateProcessor::class);
        $this->ruleRepository = Mockery::mock(RoutingRuleRepositoryInterface::class);

        $this->authorizer = Mockery::mock(PickerAuthorizer::class);
        $this->authorizer->shouldReceive('isAuthor')->andReturn(true)->byDefault();
        $this->memberPicker = Mockery::mock(MemberPickerService::class);

        $this->handler = new PickListHandler(
            telegram: $this->telegram,
            processor: $this->processor,
            ruleRepository: $this->ruleRepository,
            authorizer: $this->authorizer,
            memberPicker: $this->memberPicker,
        );
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Выбрана колонка из правила → карточка создаётся в выбранной колонке с настройками правила.
     */
    public function test_creates_card_in_picked_list(): void
    {
        $this->ruleRepository->shouldReceive('getRuleById')->once()->with(5)->andReturn($this->makeRule());
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', Mockery::any());
        $this->telegram->shouldReceive('removeInlineKeyboard')->once()->with('100', 42);
        $this->processor->shouldReceive('processWithRule')
            ->once()
            ->withArgs(fn (int $messageId, RoutingRuleData $rule) => $messageId === 100
                && $rule->id === 5
                && $rule->trelloListId === 'list-progress'
                && $rule->listName === 'In progress'
                && $rule->labelIds === ['label-1']
                && $rule->cardTitleTemplate === '{{first_name}}: {{text_preview}}');

        $this->handler->handle($this->makeCallbackDTO(), '100_5_4');
    }

    /**
     * Колонки нет среди вариантов правила → ошибка, карточка не создаётся.
     */
    public function test_answers_error_when_list_not_allowed_by_rule(): void
    {
        $this->ruleRepository->shouldReceive('getRuleById')->once()->with(5)->andReturn($this->makeRule());
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌');
        $this->telegram->shouldNotReceive('removeInlineKeyboard');
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeCallbackDTO(), '100_5_999');
    }

    /**
     * Правило не найдено → ошибка, карточка не создаётся.
     */
    public function test_answers_error_when_rule_not_found(): void
    {
        $this->ruleRepository->shouldReceive('getRuleById')->once()->with(5)->andReturn(null);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌');
        $this->telegram->shouldNotReceive('removeInlineKeyboard');
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeCallbackDTO(), '100_5_4');
    }

    /**
     * Невалидный payload → ошибка без обращения к репозиторию.
     */
    public function test_answers_error_on_invalid_payload(): void
    {
        $this->ruleRepository->shouldNotReceive('getRuleById');
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌');
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeCallbackDTO(), '100_5');
    }

    /**
     * Правило с выбором участников → после выбора колонки показывается выбор участников, карточка ещё не создаётся.
     */
    public function test_shows_member_picker_when_rule_asks_members(): void
    {
        $rule = $this->makeRule();
        $rule->askMembers = true;
        $this->ruleRepository->shouldReceive('getRuleById')->once()->with(5)->andReturn($rule);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', Mockery::any());
        $this->memberPicker->shouldReceive('ask')->once()->with(100, $rule, 4)->andReturn(true);
        $this->telegram->shouldReceive('deleteMessage')->once()->with('100', 42);
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeCallbackDTO(), '100_5_4');
    }

    /**
     * Нет доступных участников → карточка создаётся сразу.
     */
    public function test_creates_card_when_no_members_to_pick(): void
    {
        $rule = $this->makeRule();
        $rule->askMembers = true;
        $this->ruleRepository->shouldReceive('getRuleById')->once()->andReturn($rule);
        $this->telegram->shouldReceive('answerCallbackQuery')->once();
        $this->memberPicker->shouldReceive('ask')->once()->andReturn(false);
        $this->telegram->shouldReceive('removeInlineKeyboard')->once()->with('100', 42);
        $this->processor->shouldReceive('processWithRule')->once();

        $this->handler->handle($this->makeCallbackDTO(), '100_5_4');
    }

    /**
     * Нажал не автор сообщения → отказ, карточка не создаётся.
     */
    public function test_rejects_non_author(): void
    {
        $this->authorizer->shouldReceive('isAuthor')->once()->andReturn(false);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '⛔ Только автор сообщения может это делать');
        $this->ruleRepository->shouldNotReceive('getRuleById');
        $this->processor->shouldNotReceive('processWithRule');

        $this->handler->handle($this->makeCallbackDTO(), '100_5_4');
    }

    private function makeCallbackDTO(): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO(
            callbackId: 'cq-1',
            chatId: '100',
            messageId: 42,
            data: 'pick_list:100_5_4',
            languageCode: 'ru',
            userId: 555,
        );
    }

    private function makeRule(): RoutingRuleData
    {
        return new RoutingRuleData(
            id: 5,
            chatId: null,
            chatType: null,
            command: '/task',
            hasPhoto: null,
            isForwarded: null,
            trelloListId: 'list-backlog',
            listName: 'Backlog',
            labelIds: ['label-1'],
            memberIds: [],
            cardTitleTemplate: '{{first_name}}: {{text_preview}}',
            cardDescriptionTemplate: '{{text}}',
            priority: 0,
            pickerLists: [
                new TrelloListOption(id: 3, trelloListId: 'list-backlog', name: 'Backlog'),
                new TrelloListOption(id: 4, trelloListId: 'list-progress', name: 'In progress'),
            ],
        );
    }
}
