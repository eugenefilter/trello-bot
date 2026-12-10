<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use Mockery;
use TelegramBot\Services\BotCommandsSynchronizer;
use Tests\TestCase;

class SyncBotCommandsCommandTest extends TestCase
{
    public function test_syncs_bot_commands_menu(): void
    {
        $synchronizer = Mockery::mock(BotCommandsSynchronizer::class);
        $synchronizer->shouldReceive('sync')->once()->andReturn(2);
        $this->app->instance(BotCommandsSynchronizer::class, $synchronizer);

        $this->artisan('telegram:sync-commands')
            ->expectsOutputToContain('2')
            ->assertSuccessful();
    }
}
