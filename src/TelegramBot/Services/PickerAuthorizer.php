<?php

declare(strict_types=1);

namespace TelegramBot\Services;

use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;

/**
 * Проверяет, что кнопки выбора (колонка, участники, отмена) нажимает автор исходного сообщения.
 */
class PickerAuthorizer
{
    public function __construct(
        private readonly TelegramMessageRepositoryInterface $repository,
    ) {}

    public function isAuthor(TelegramCallbackDTO $dto, int $telegramMessageId): bool
    {
        if ($dto->userId === null) {
            return false;
        }

        $authorId = $this->repository->getPayload($telegramMessageId)['message']['from']['id'] ?? null;

        return $authorId !== null && (int) $authorId === $dto->userId;
    }
}
