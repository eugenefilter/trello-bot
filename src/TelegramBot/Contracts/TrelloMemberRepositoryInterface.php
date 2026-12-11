<?php

declare(strict_types=1);

namespace TelegramBot\Contracts;

use TelegramBot\DTOs\TrelloMemberOption;

/**
 * Источник участников Trello-доски для выбора в Telegram.
 */
interface TrelloMemberRepositoryInterface
{
    /**
     * Активные участники доски, к которой относится правило, по алфавиту.
     *
     * @return TrelloMemberOption[]
     */
    public function getOptionsForRule(int $ruleId): array;

    /**
     * trello_members.id участника, привязанного к Telegram-пользователю, или null.
     */
    public function findIdByTelegramUserId(int $telegramUserId): ?int;

    /**
     * Реальные Trello ID участников по их trello_members.id.
     *
     * @param  int[]  $ids
     * @return string[]
     */
    public function findTrelloIds(array $ids): array;
}
