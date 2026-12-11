<?php

declare(strict_types=1);

namespace TelegramBot\Repositories;

use App\Models\RoutingRule;
use App\Models\TrelloList;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TrelloListOption;

/**
 * Eloquent-реализация репозитория правил маршрутизации.
 *
 * Единственное место в пакете, которое знает об Eloquent-модели RoutingRule.
 * Загружает связанный TrelloList, чтобы получить реальный trello_list_id из Trello API.
 */
class EloquentRoutingRuleRepository implements RoutingRuleRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function getActiveRules(): array
    {
        return RoutingRule::query()
            ->where('is_active', true)
            ->with('targetList')                // eager load — нужен trello_list_id из связи
            ->orderByDesc('priority')
            ->get()
            ->map(fn (RoutingRule $rule) => $this->toData($rule))
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getRuleById(int $id): ?RoutingRuleData
    {
        /** @var RoutingRule|null $rule */
        $rule = RoutingRule::query()
            ->where('is_active', true)
            ->with('targetList')
            ->find($id);

        if ($rule === null) {
            return null;
        }

        return $this->toData($rule);
    }

    private function toData(RoutingRule $rule): RoutingRuleData
    {
        return new RoutingRuleData(
            id: $rule->id,
            chatId: $rule->telegram_chat_id,
            chatType: $rule->chat_type,
            command: $rule->command,
            hasPhoto: $rule->has_photo,
            isForwarded: $rule->is_forwarded,
            trelloListId: $rule->targetList->trello_list_id,
            listName: $rule->targetList->name,
            labelIds: $rule->label_ids ?? [],
            memberIds: $rule->member_ids ?? [],
            cardTitleTemplate: $rule->card_title_template,
            cardDescriptionTemplate: $rule->card_description_template,
            priority: $rule->priority,
            pickerLists: $this->resolvePickerLists($rule),
            name: (string) $rule->name,
            askMembers: (bool) $rule->ask_members,
        );
    }

    /**
     * Колонки, из которых пользователь выбирает при ask_list = true:
     * явно выбранные в picker_list_ids, иначе все активные колонки доски целевого списка.
     *
     * @return TrelloListOption[]
     */
    private function resolvePickerLists(RoutingRule $rule): array
    {
        if (! $rule->ask_list) {
            return [];
        }

        $query = TrelloList::query()->where('is_active', true)->orderBy('id');

        if (! empty($rule->picker_list_ids)) {
            $query->whereIn('id', $rule->picker_list_ids);
        } else {
            $query->where('connection_id', $rule->targetList->connection_id);
        }

        return $query->get()
            ->map(fn (TrelloList $list) => new TrelloListOption(
                id: $list->id,
                trelloListId: $list->trello_list_id,
                name: $list->name,
            ))
            ->all();
    }
}
