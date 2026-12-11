<?php

declare(strict_types=1);

namespace TelegramBot\Repositories;

use App\Models\RoutingRule;
use App\Models\TrelloMember;
use App\Models\TrelloMemberBinding;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use TelegramBot\DTOs\TrelloMemberOption;

class EloquentTrelloMemberRepository implements TrelloMemberRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function getOptionsForRule(int $ruleId): array
    {
        $rule = RoutingRule::query()->with('targetList')->find($ruleId);

        if ($rule === null) {
            return [];
        }

        return TrelloMember::query()
            ->where('connection_id', $rule->targetList->connection_id)
            ->where('is_active', true)
            ->get()
            ->map(fn (TrelloMember $member) => new TrelloMemberOption(
                id: $member->id,
                trelloMemberId: $member->trello_member_id,
                name: $member->full_name !== '' && $member->full_name !== null ? $member->full_name : (string) $member->username,
            ))
            ->sortBy(fn (TrelloMemberOption $option) => mb_strtolower($option->name))
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function findIdByTelegramUserId(int $telegramUserId): ?int
    {
        $binding = TrelloMemberBinding::query()->where('telegram_user_id', $telegramUserId)->first();

        return $binding?->trello_member_id;
    }

    /**
     * {@inheritDoc}
     */
    public function findTrelloIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return TrelloMember::query()->whereIn('id', $ids)->pluck('trello_member_id')->all();
    }
}
