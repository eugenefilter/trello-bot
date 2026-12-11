<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\MemberPickerService;
use TelegramBot\Services\MemberPickSessionStore;
use TelegramBot\Services\PickerAuthorizer;

/**
 * Обрабатывает действие "pick_member:{messageId}_{memberId}" — отмечает или снимает участника.
 */
class PickMemberHandler implements CallbackActionHandlerInterface
{
    use ResolvesCallbackLocale;

    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly PickerAuthorizer $authorizer,
        private readonly MemberPickSessionStore $sessions,
        private readonly RoutingRuleRepositoryInterface $ruleRepository,
        private readonly MemberPickerService $picker,
    ) {}

    public function handle(TelegramCallbackDTO $dto, string $payload): void
    {
        $parts = explode('_', $payload);

        if (count($parts) !== 2 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            $this->telegram->answerCallbackQuery($dto->callbackId, '❌');

            return;
        }

        [$messageId, $memberId] = array_map('intval', $parts);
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

        $session = $session->toggle($memberId);
        $this->sessions->put($messageId, $session);

        $this->telegram->answerCallbackQuery($dto->callbackId, '');
        $this->telegram->updateInlineKeyboard(
            $dto->chatId,
            $dto->messageId,
            $this->picker->buildKeyboard($messageId, $rule, $session, $locale),
        );
    }
}
