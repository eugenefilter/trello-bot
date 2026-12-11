<?php

declare(strict_types=1);

namespace TelegramBot\Services;

use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use TelegramBot\Contracts\UpdateParserInterface;
use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TrelloMemberOption;

/**
 * Выбор участников карточки: показывает компактную inline-клавиатуру (по два участника в ряд)
 * и строит её заново при каждом нажатии. Участники, заданные в правиле, в выбор не попадают —
 * они добавляются в карточку всегда.
 */
class MemberPickerService
{
    private const SUPPORTED_LOCALES = ['en', 'ru', 'uk', 'pl'];

    private const BUTTONS_PER_ROW = 2;

    private const NAME_MAX_LENGTH = 24;

    public function __construct(
        private readonly TelegramAdapterInterface $telegram,
        private readonly UpdateParserInterface $parser,
        private readonly TelegramMessageRepositoryInterface $messages,
        private readonly TrelloMemberRepositoryInterface $members,
        private readonly MemberPickSessionStore $sessions,
    ) {}

    /**
     * Показывает выбор участников. Возвращает false, если выбирать не из кого (карточку нужно создать сразу).
     */
    public function ask(int $telegramMessageId, RoutingRuleData $rule, ?int $listOptionId): bool
    {
        $dto = $this->parser->parse($this->messages->getPayload($telegramMessageId));
        $options = $this->availableOptions($rule);

        if ($dto === null || $options === []) {
            return false;
        }

        $authorMemberId = $this->members->findIdByTelegramUserId($dto->userId);
        $preselected = in_array($authorMemberId, array_map(fn (TrelloMemberOption $o) => $o->id, $options), true)
            ? [$authorMemberId]
            : [];

        $session = new MemberPickSession($rule->id, $listOptionId, $preselected);
        $this->sessions->put($telegramMessageId, $session);

        $locale = $this->resolveLocale($dto->languageCode);

        $this->telegram->sendMessage(
            $dto->chatId,
            trans('bot.pick_members', [], $locale),
            ['reply_markup' => json_encode([
                'inline_keyboard' => $this->buildKeyboard($telegramMessageId, $rule, $session, $locale),
            ])],
        );

        $this->messages->markSkipped($telegramMessageId, 'Показан выбор участников');

        return true;
    }

    /**
     * @return array<int, array<int, array<string, string>>>
     */
    public function buildKeyboard(int $telegramMessageId, RoutingRuleData $rule, MemberPickSession $session, string $locale): array
    {
        $buttons = array_map(fn (TrelloMemberOption $option) => [
            'text' => (in_array($option->id, $session->selectedIds, true) ? '✅ ' : '').mb_substr($option->name, 0, self::NAME_MAX_LENGTH),
            'callback_data' => "pick_member:{$telegramMessageId}_{$option->id}",
        ], $this->availableOptions($rule));

        $rows = array_chunk($buttons, self::BUTTONS_PER_ROW);

        $rows[] = [
            ['text' => trans('bot.create_button', [], $locale), 'callback_data' => "pick_members_done:{$telegramMessageId}"],
            ['text' => trans('bot.cancel_button', [], $locale), 'callback_data' => "pick_list_cancel:{$telegramMessageId}"],
        ];

        return $rows;
    }

    /**
     * @return TrelloMemberOption[]
     */
    private function availableOptions(RoutingRuleData $rule): array
    {
        return array_values(array_filter(
            $this->members->getOptionsForRule($rule->id),
            fn (TrelloMemberOption $option) => ! in_array($option->trelloMemberId, $rule->memberIds, true),
        ));
    }

    private function resolveLocale(?string $languageCode): string
    {
        return in_array($languageCode, self::SUPPORTED_LOCALES, true) ? $languageCode : 'en';
    }
}
