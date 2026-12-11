<?php

declare(strict_types=1);

namespace Tests\Unit\CallbackHandlers;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\CallbackHandlers\PickListCancelHandler;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;
use Tests\TestCase;

class PickListCancelHandlerTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $repository;

    private MockInterface $authorizer;

    private MemberPickSessionStore $sessions;

    private PickListCancelHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->repository = Mockery::mock(TelegramMessageRepositoryInterface::class);

        $this->authorizer = Mockery::mock(PickerAuthorizer::class);
        $this->authorizer->shouldReceive('isAuthor')->andReturn(true)->byDefault();
        $this->sessions = new MemberPickSessionStore;

        $this->handler = new PickListCancelHandler(
            telegram: $this->telegram,
            repository: $this->repository,
            authorizer: $this->authorizer,
            sessions: $this->sessions,
        );
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Отмена → сообщение с кнопками удаляется, исходное сообщение помечается отменённым, карточка не создаётся.
     */
    public function test_cancels_card_creation(): void
    {
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌ Card creation cancelled');
        $this->telegram->shouldReceive('deleteMessage')->once()->with('100', 42);
        $this->repository->shouldReceive('markSkipped')->once()->with(100, 'Создание карточки отменено пользователем');

        $this->handler->handle($this->makeCallbackDTO('en'), '100');
    }

    /**
     * Текст ответа берётся из локали пользователя.
     */
    public function test_answers_in_user_locale(): void
    {
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌ Создание карточки отменено');
        $this->telegram->shouldReceive('deleteMessage')->once();
        $this->repository->shouldReceive('markSkipped')->once();

        $this->handler->handle($this->makeCallbackDTO('ru'), '100');
    }

    /**
     * Невалидный payload → ошибка, ничего не удаляется и не помечается.
     */
    public function test_answers_error_on_invalid_payload(): void
    {
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '❌');
        $this->telegram->shouldNotReceive('deleteMessage');
        $this->repository->shouldNotReceive('markSkipped');

        $this->handler->handle($this->makeCallbackDTO('en'), 'abc');
    }

    /**
     * Нажал не автор сообщения → отказ, ничего не удаляется.
     */
    public function test_rejects_non_author(): void
    {
        $this->authorizer->shouldReceive('isAuthor')->once()->andReturn(false);
        $this->telegram->shouldReceive('answerCallbackQuery')->once()->with('cq-1', '⛔ Только автор сообщения может это делать');
        $this->telegram->shouldNotReceive('deleteMessage');
        $this->repository->shouldNotReceive('markSkipped');

        $this->handler->handle($this->makeCallbackDTO('ru'), '100');
    }

    /**
     * Отмена сбрасывает сохранённый выбор участников.
     */
    public function test_cancel_forgets_member_pick_session(): void
    {
        $this->sessions->put(100, new MemberPickSession(5, null, [1]));
        $this->telegram->shouldReceive('answerCallbackQuery');
        $this->telegram->shouldReceive('deleteMessage');
        $this->repository->shouldReceive('markSkipped');

        $this->handler->handle($this->makeCallbackDTO('ru'), '100');

        $this->assertNull($this->sessions->get(100));
    }

    private function makeCallbackDTO(string $locale): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO(
            callbackId: 'cq-1',
            chatId: '100',
            messageId: 42,
            data: 'pick_list_cancel:100',
            languageCode: $locale,
            userId: 555,
        );
    }
}
