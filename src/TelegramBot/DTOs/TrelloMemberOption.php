<?php

declare(strict_types=1);

namespace TelegramBot\DTOs;

/**
 * Участник Trello-доски, доступный для выбора в inline-клавиатуре.
 */
class TrelloMemberOption
{
    /**
     * @param  int  $id  Первичный ключ trello_members (короткий — влезает в callback_data)
     * @param  string  $trelloMemberId  Реальный ID участника в Trello
     * @param  string  $name  Имя для кнопки
     */
    public function __construct(
        public int $id,
        public string $trelloMemberId,
        public string $name,
    ) {}
}
