<?php

declare(strict_types=1);

namespace TelegramBot\Services;

use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\DTOs\RoutingRuleData;

/**
 * Заполняет меню бота (кнопка «Menu» в Telegram) командами из активных правил маршрутизации.
 *
 * Правила без чата → меню по умолчанию. Правила конкретного чата → отдельное меню этого чата,
 * в которое также входят глобальные команды (меню чата полностью заменяет меню по умолчанию).
 * Описание команды — название правила (если пусто — название колонки).
 * Меню общих областей (все группы, лички, админы) удаляются: они перекрывают меню по умолчанию.
 */
class BotCommandsSynchronizer
{
    private const COMMAND_PATTERN = '/^[a-z0-9_]{1,32}$/';

    private const DESCRIPTION_MAX_LENGTH = 256;

    private const OVERRIDING_SCOPES = ['all_private_chats', 'all_group_chats', 'all_chat_administrators'];

    public function __construct(
        private readonly RoutingRuleRepositoryInterface $rules,
        private readonly TelegramAdapterInterface $telegram,
    ) {}

    /**
     * @return int Количество обновлённых меню (по умолчанию + по чатам)
     */
    public function sync(): int
    {
        $rules = $this->rules->getActiveRules();

        $globalRules = array_filter($rules, fn (RoutingRuleData $rule): bool => $rule->chatId === null);
        $updatedMenus = 0;

        if ($this->telegram->setMyCommands($this->buildCommands($globalRules), null)) {
            $updatedMenus++;
        }

        foreach (self::OVERRIDING_SCOPES as $scope) {
            $this->telegram->deleteMyCommands($scope);
        }

        $chatIds = array_unique(array_filter(array_map(fn (RoutingRuleData $rule): ?int => $rule->chatId, $rules)));

        foreach ($chatIds as $chatId) {
            $chatRules = array_filter($rules, fn (RoutingRuleData $rule): bool => $rule->chatId === $chatId);

            if ($this->telegram->setMyCommands($this->buildCommands([...$chatRules, ...$globalRules]), (string) $chatId)) {
                $updatedMenus++;
            }
        }

        return $updatedMenus;
    }

    /**
     * @param  RoutingRuleData[]  $rules
     * @return array<int, array{command: string, description: string}>
     */
    private function buildCommands(array $rules): array
    {
        $commands = [];

        foreach ($rules as $rule) {
            $command = $this->normalizeCommand($rule->command);

            if ($command === null || isset($commands[$command])) {
                continue;
            }

            $description = trim($rule->name) !== '' ? trim($rule->name) : $rule->listName;

            $commands[$command] = [
                'command' => $command,
                'description' => mb_substr($description, 0, self::DESCRIPTION_MAX_LENGTH),
            ];
        }

        return array_values($commands);
    }

    /**
     * "/Task@itsell_bot" → "task". Null — если команда пустая или недопустима для Telegram.
     */
    private function normalizeCommand(?string $command): ?string
    {
        if ($command === null) {
            return null;
        }

        $normalized = mb_strtolower(ltrim(explode('@', trim($command))[0], '/'));

        return preg_match(self::COMMAND_PATTERN, $normalized) === 1 ? $normalized : null;
    }
}
