<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;

/**
 * Обрабатывает действие "pick_list_cancel:{messageId}" — отмена создания карточки при выборе колонки.
 *
 * Удаляет сообщение с кнопками колонок и помечает исходное сообщение как отменённое.
 */
class PickListCancelHandler implements CallbackActionHandlerInterface
{
    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly TelegramMessageRepositoryInterface $repository,
    ) {}

    public function handle(TelegramCallbackDTO $dto, string $payload): void
    {
        if (! ctype_digit($payload)) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        $locale = in_array($dto->languageCode, ['en', 'ru', 'uk', 'pl'], strict: true)
            ? $dto->languageCode
            : 'en';

        $this->telegram->answerCallbackQuery($dto->callbackId, trans('bot.card_creation_cancelled', [], $locale));
        $this->telegram->deleteMessage($dto->chatId, $dto->messageId);
        $this->repository->markSkipped((int) $payload, 'Создание карточки отменено пользователем');
    }
}
