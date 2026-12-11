<?php

declare(strict_types=1);

namespace TelegramBot\Services;

use Illuminate\Support\Facades\Cache;
use TelegramBot\DTOs\MemberPickSession;

/**
 * Хранит промежуточный выбор участников между нажатиями кнопок (ключ — id записи telegram_messages).
 */
class MemberPickSessionStore
{
    private const TTL_SECONDS = 86400;

    public function put(int $telegramMessageId, MemberPickSession $session): void
    {
        Cache::put($this->key($telegramMessageId), [
            'rule_id' => $session->ruleId,
            'list_option_id' => $session->listOptionId,
            'selected_ids' => $session->selectedIds,
        ], self::TTL_SECONDS);
    }

    public function get(int $telegramMessageId): ?MemberPickSession
    {
        $data = Cache::get($this->key($telegramMessageId));

        if (! is_array($data)) {
            return null;
        }

        return new MemberPickSession($data['rule_id'], $data['list_option_id'], $data['selected_ids']);
    }

    public function forget(int $telegramMessageId): void
    {
        Cache::forget($this->key($telegramMessageId));
    }

    private function key(int $telegramMessageId): string
    {
        return "member_pick:{$telegramMessageId}";
    }
}
