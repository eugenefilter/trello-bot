<?php

declare(strict_types=1);

namespace Tests\Unit\CallbackHandlers;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\CallbackHandlers\PickMemberHandler;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickerService;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;
use Tests\TestCase;

class PickMemberHandlerTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $authorizer;

    private MockInterface $ruleRepository;

    private MockInterface $picker;

    private MemberPickSessionStore $sessions;

    private PickMemberHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->authorizer = Mockery::mock(PickerAuthorizer::class);
        $this->ruleRepository = Mockery::mock(RoutingRuleRepositoryInterface::class);
        $this->picker = Mockery::mock(MemberPickerService::class);
        $this->sessions = new MemberPickSessionStore;

        $this->handler = new PickMemberHandler($this->telegram, $this->authorizer, $this->sessions, $this->ruleRepository, $this->picker);
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    public function test_toggles_member_and_updates_keyboard(): void
    {
        $this->sessions->put(10, new MemberPickSession(5, null, [1]));
        $this->authorizer->shouldReceive('isAuthor')->once()->andReturn(true);
        $this->ruleRepository->shouldReceive('getRuleById')->with(5)->andReturn($this->makeRule());
        $this->picker->shouldReceive('buildKeyboard')
            ->once()
            ->withArgs(fn (int $id, RoutingRuleData $rule, MemberPickSession $s, string $locale) => $id === 10 && $s->selectedIds === [1, 2] && $locale === 'ru')
            ->andReturn([[['text' => 'x', 'callback_data' => 'y:1']]]);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', Mockery::any());
        $this->telegram->shouldReceive('updateInlineKeyboard')->once()->with('100', 42, [[['text' => 'x', 'callback_data' => 'y:1']]]);

        $this->handler->handle($this->makeDto(), '10_2');

        $this->assertSame([1, 2], $this->sessions->get(10)->selectedIds);
    }

    public function test_non_author_is_rejected(): void
    {
        $this->sessions->put(10, new MemberPickSession(5, null, []));
        $this->authorizer->shouldReceive('isAuthor')->once()->andReturn(false);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '⛔ Только автор сообщения может это делать');
        $this->telegram->shouldNotReceive('updateInlineKeyboard');

        $this->handler->handle($this->makeDto(), '10_2');

        $this->assertSame([], $this->sessions->get(10)->selectedIds);
    }

    public function test_expired_session_answers_error(): void
    {
        $this->authorizer->shouldReceive('isAuthor')->andReturn(true);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌ Выбор устарел, отправьте команду заново');
        $this->telegram->shouldReceive('removeInlineKeyboard')->once()->with('100', 42);
        $this->telegram->shouldNotReceive('updateInlineKeyboard');

        $this->handler->handle($this->makeDto(), '10_2');
    }

    public function test_invalid_payload_answers_error(): void
    {
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌');

        $this->handler->handle($this->makeDto(), 'abc');
    }

    private function makeDto(): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO('cq-1', '100', 42, 'pick_member:10_2', 'ru', 555);
    }

    private function makeRule(): RoutingRuleData
    {
        return new RoutingRuleData(5, null, null, '/task', null, null, 'l', 'L', [], [], 't', 'd', 0, askMembers: true);
    }
}
