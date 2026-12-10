<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use TelegramBot\Services\BotCommandsSynchronizer;

/**
 * Обновляет меню команд бота в Telegram после изменения правил маршрутизации.
 */
class SyncBotCommandsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function handle(BotCommandsSynchronizer $synchronizer): void
    {
        $synchronizer->sync();
    }
}
