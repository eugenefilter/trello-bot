<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;
use TelegramBot\Services\TelegramUpdateProcessor;

/**
 * Обрабатывает действие "pick_members_done:{messageId}" — создаёт карточку с выбранными участниками.
 *
 * Участники из правила добавляются всегда, выбранные пользователем — дополнительно.
 */
class PickMembersDoneHandler implements CallbackActionHandlerInterface
{
    use ResolvesCallbackLocale;

    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly PickerAuthorizer $authorizer,
        private readonly MemberPickSessionStore $sessions,
        private readonly RoutingRuleRepositoryInterface $ruleRepository,
        private readonly TrelloMemberRepositoryInterface $members,
        private readonly TelegramUpdateProcessor $processor,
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

        $session = $this->sessions->get($messageId);
        $rule = $session !== null ? $this->ruleRepository->getRuleById($session->ruleId) : null;

        if ($session === null || $rule === null) {
            $this->telegram->answerCallbackQuery($dto->callbackId, trans('bot.pick_expired', [], $locale));
            $this->telegram->removeInlineKeyboard($dto->chatId, $dto->messageId);

            return;
        }

        $list = $session->listOptionId !== null ? $rule->findPickerList($session->listOptionId) : null;

        if ($list !== null) {
            $rule = $rule->withList($list);
        }

        $rule = $rule->withExtraMemberIds($this->members->findTrelloIds($session->selectedIds));

        $this->sessions->forget($messageId);
        $this->telegram->answerCallbackQuery($dto->callbackId, '⏳');
        $this->telegram->deleteMessage($dto->chatId, $dto->messageId);

        $this->processor->processWithRule($messageId, $rule);
    }
}
