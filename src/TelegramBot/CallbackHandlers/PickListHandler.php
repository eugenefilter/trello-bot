<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickerService;
use TelegramBot\Services\PickerAuthorizer;
use TelegramBot\Services\TelegramUpdateProcessor;

/**
 * Обрабатывает действие "pick_list:{messageId}_{ruleId}_{listId}".
 *
 * Вызывается когда пользователь выбирает колонку для правила с ask_list = true.
 * Создаёт карточку в выбранной колонке с метками, участниками и шаблонами правила.
 */
class PickListHandler implements CallbackActionHandlerInterface
{
    use ResolvesCallbackLocale;

    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly TelegramUpdateProcessor $processor,
        private readonly RoutingRuleRepositoryInterface $ruleRepository,
        private readonly PickerAuthorizer $authorizer,
        private readonly MemberPickerService $memberPicker,
    ) {}

    public function handle(TelegramCallbackDTO $dto, string $payload): void
    {
        $parts = explode('_', $payload);

        if (count($parts) !== 3) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        [$messageId, $ruleId, $listId] = array_map('intval', $parts);

        if (! $this->authorizer->isAuthor($dto, $messageId)) {
            $this->telegram->answerCallbackQuery(
                $dto->callbackId,
                trans('bot.only_author', [], $this->resolveLocale($dto->languageCode)),
            );

            return;
        }

        $rule = $this->ruleRepository->getRuleById($ruleId);
        $list = $rule?->findPickerList($listId);

        if ($rule === null || $list === null) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        $this->telegram->answerCallbackQuery($dto->callbackId, '⏳');

        if ($rule->askMembers && $this->memberPicker->ask($messageId, $rule, $list->id)) {
            $this->telegram->deleteMessage($dto->chatId, $dto->messageId);

            return;
        }

        $this->telegram->removeInlineKeyboard($dto->chatId, $dto->messageId);

        $this->processor->processWithRule($messageId, $rule->withList($list));
    }
}
