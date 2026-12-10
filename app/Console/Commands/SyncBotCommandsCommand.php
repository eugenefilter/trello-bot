<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use TelegramBot\Services\BotCommandsSynchronizer;

class SyncBotCommandsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'telegram:sync-commands';

    /**
     * @var string
     */
    protected $description = 'Заполнить меню бота в Telegram командами из активных правил маршрутизации';

    public function handle(BotCommandsSynchronizer $synchronizer): int
    {
        $updatedMenus = $synchronizer->sync();

        $this->info("Обновлено меню: {$updatedMenus}");

        return self::SUCCESS;
    }
}
