<?php

declare(strict_types=1);

namespace Tests\Unit\CallbackHandlers;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\CallbackHandlers\PickListCancelHandler;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use Tests\TestCase;

class PickListCancelHandlerTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $repository;

    private PickListCancelHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->repository = Mockery::mock(TelegramMessageRepositoryInterface::class);

        $this->handler = new PickListCancelHandler(
            telegram: $this->telegram,
            repository: $this->repository,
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

    private function makeCallbackDTO(string $locale): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO(
            callbackId: 'cq-1',
            chatId: '100',
            messageId: 42,
            data: 'pick_list_cancel:100',
            languageCode: $locale,
        );
    }
}
