<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\TelegramUpdateProcessor;

/**
 * Обрабатывает действие "pick_list:{messageId}_{ruleId}_{listId}".
 *
 * Вызывается когда пользователь выбирает колонку для правила с ask_list = true.
 * Создаёт карточку в выбранной колонке с метками, участниками и шаблонами правила.
 */
class PickListHandler implements CallbackActionHandlerInterface
{
    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly TelegramUpdateProcessor $processor,
        private readonly RoutingRuleRepositoryInterface $ruleRepository,
    ) {}

    public function handle(TelegramCallbackDTO $dto, string $payload): void
    {
        $parts = explode('_', $payload);

        if (count($parts) !== 3) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        [$messageId, $ruleId, $listId] = array_map('intval', $parts);

        $rule = $this->ruleRepository->getRuleById($ruleId);
        $list = $rule?->findPickerList($listId);

        if ($rule === null || $list === null) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        $this->telegram->answerCallbackQuery($dto->callbackId, '⏳');
        $this->telegram->removeInlineKeyboard($dto->chatId, $dto->messageId);

        $this->processor->processWithRule($messageId, $rule->withList($list));
    }
}
