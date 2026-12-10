<?php

declare(strict_types=1);

namespace TelegramBot\DTOs;

/**
 * Вариант колонки Trello для выбора пользователем через inline-кнопки.
 */
class TrelloListOption
{
    /**
     * @param  int  $id  Первичный ключ записи trello_lists в БД (короткий — влезает в callback_data)
     * @param  string  $trelloListId  Реальный ID списка в Trello
     * @param  string  $name  Название колонки (текст кнопки)
     */
    public function __construct(
        public int $id,
        public string $trelloListId,
        public string $name,
    ) {}
}
