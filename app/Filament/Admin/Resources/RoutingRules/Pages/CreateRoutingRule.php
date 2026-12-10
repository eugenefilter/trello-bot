<?php

namespace App\Filament\Admin\Resources\RoutingRules\Pages;

use App\Filament\Admin\Resources\RoutingRules\RoutingRuleResource;
use App\Jobs\SyncBotCommandsJob;
use Filament\Resources\Pages\CreateRecord;

class CreateRoutingRule extends CreateRecord
{
    protected static string $resource = RoutingRuleResource::class;

    protected function afterCreate(): void
    {
        SyncBotCommandsJob::dispatch();
    }
}
