<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;

/**
 * Обрабатывает действие "pick_list_cancel:{messageId}" — отмена создания карточки при выборе колонки.
 *
 * Удаляет сообщение с кнопками колонок и помечает исходное сообщение как отменённое.
 */
class PickListCancelHandler implements CallbackActionHandlerInterface
{
    use ResolvesCallbackLocale;

    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly TelegramMessageRepositoryInterface $repository,
        private readonly PickerAuthorizer $authorizer,
        private readonly MemberPickSessionStore $sessions,
    ) {}

    public function handle(TelegramCallbackDTO $dto, string $payload): void
    {
        if (! ctype_digit($payload)) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        $messageId = (int) $payload;
        $locale = $this->resolveLocale($dto->languageCode);

        if (! $this->authorizer->isAuthor($dto, $messageId)) {
            $this->telegram->answerCallbackQuery($dto->callbackId, trans('bot.only_author', [], $locale));

            return;
        }

        $this->sessions->forget($messageId);
        $this->telegram->answerCallbackQuery($dto->callbackId, trans('bot.card_creation_cancelled', [], $locale));
        $this->telegram->deleteMessage($dto->chatId, $dto->messageId);
        $this->repository->markSkipped($messageId, 'Создание карточки отменено пользователем');
    }
}
