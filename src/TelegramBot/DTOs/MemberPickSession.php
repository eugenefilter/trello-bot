<?php

declare(strict_types=1);

namespace TelegramBot\DTOs;

/**
 * Промежуточное состояние выбора участников: правило, выбранная колонка и отмеченные участники.
 */
class MemberPickSession
{
    /**
     * @param  int  $ruleId  ID правила маршрутизации
     * @param  int|null  $listOptionId  trello_lists.id выбранной колонки (null = колонка правила)
     * @param  int[]  $selectedIds  trello_members.id отмеченных участников
     */
    public function __construct(
        public int $ruleId,
        public ?int $listOptionId,
        public array $selectedIds,
    ) {}

    /**
     * Копия с переключённым участником (добавлен или убран).
     */
    public function toggle(int $memberId): self
    {
        $selected = in_array($memberId, $this->selectedIds, true)
            ? array_values(array_diff($this->selectedIds, [$memberId]))
            : [...$this->selectedIds, $memberId];

        return new self($this->ruleId, $this->listOptionId, $selected);
    }
}
