<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Admin\Resources\RoutingRules\Pages\CreateRoutingRule;
use App\Filament\Admin\Resources\RoutingRules\Pages\EditRoutingRule;
use App\Filament\Admin\Resources\RoutingRules\Pages\ListRoutingRules;
use App\Jobs\SyncBotCommandsJob;
use App\Models\RoutingRule;
use App\Models\TrelloConnection;
use App\Models\TrelloList;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class RoutingRuleAdminTest extends TestCase
{
    use RefreshDatabase;

    private TrelloList $list;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        Queue::fake();

        $connection = TrelloConnection::factory()->create();
        $this->list = TrelloList::create([
            'connection_id' => $connection->id,
            'trello_list_id' => 'list-backlog',
            'board_id' => $connection->board_id,
            'name' => 'Backlog',
            'is_active' => true,
        ]);
    }

    public function test_command_field_offers_existing_commands(): void
    {
        $this->makeRule('/task');
        $this->makeRule('/bug');
        $this->makeRule('/bug');
        $this->makeRule(null);

        Livewire::test(CreateRoutingRule::class)
            ->assertFormFieldExists(
                'command',
                fn (Select $field): bool => $field->getOptions() === ['/bug' => '/bug', '/task' => '/task'],
            );
    }

    public function test_command_search_offers_typed_command_as_new_option(): void
    {
        $this->makeRule('/task');
        $this->makeRule('/bug');

        Livewire::test(CreateRoutingRule::class)
            ->assertFormFieldExists(
                'command',
                fn (Select $field): bool => $field->getSearchResults('ta') === ['/task' => '/task', '/ta' => '/ta']
                    && $field->getSearchResults('/task') === ['/task' => '/task']
                    && $field->getSearchResults('idea ') === ['/idea' => '/idea'],
            );
    }

    public function test_command_field_accepts_new_command(): void
    {
        $this->makeRule('/bug');

        Livewire::test(CreateRoutingRule::class)
            ->fillForm([
                'name' => 'Idea',
                'command' => '/idea',
                'target_list_id' => $this->list->id,
                'card_title_template' => '{{text_preview}}',
                'card_description_template' => '{{text}}',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('routing_rules', ['name' => 'Idea', 'command' => '/idea']);
        Queue::assertPushed(SyncBotCommandsJob::class);
    }

    public function test_rule_can_enable_member_picker(): void
    {
        Livewire::test(CreateRoutingRule::class)
            ->fillForm([
                'name' => 'Idea',
                'command' => '/idea',
                'target_list_id' => $this->list->id,
                'ask_members' => true,
                'card_title_template' => '{{text_preview}}',
                'card_description_template' => '{{text}}',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(RoutingRule::query()->where('name', 'Idea')->firstOrFail()->ask_members);
    }

    public function test_saving_rule_syncs_bot_commands(): void
    {
        $rule = $this->makeRule('/task');

        Livewire::test(EditRoutingRule::class, ['record' => $rule->id])
            ->fillForm(['name' => 'Задача'])
            ->call('save')
            ->assertHasNoFormErrors();

        Queue::assertPushed(SyncBotCommandsJob::class);
    }

    public function test_deleting_rule_on_edit_page_syncs_bot_commands(): void
    {
        $rule = $this->makeRule('/task');

        Livewire::test(EditRoutingRule::class, ['record' => $rule->id])
            ->callAction(DeleteAction::class);

        $this->assertModelMissing($rule);
        Queue::assertPushed(SyncBotCommandsJob::class);
    }

    public function test_deleting_rule_in_table_syncs_bot_commands(): void
    {
        $rule = $this->makeRule('/task');

        Livewire::test(ListRoutingRules::class)
            ->callAction(TestAction::make('delete')->table($rule));

        $this->assertModelMissing($rule);
        Queue::assertPushed(SyncBotCommandsJob::class);
    }

    public function test_bulk_deleting_rules_syncs_bot_commands(): void
    {
        $rules = [$this->makeRule('/task'), $this->makeRule('/bug')];

        Livewire::test(ListRoutingRules::class)
            ->selectTableRecords($rules)
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertModelMissing($rules[0]);
        Queue::assertPushed(SyncBotCommandsJob::class);
    }

    private function makeRule(?string $command): RoutingRule
    {
        return RoutingRule::create([
            'name' => 'Rule '.($command ?? 'any'),
            'command' => $command,
            'target_list_id' => $this->list->id,
            'card_title_template' => '{{text_preview}}',
            'card_description_template' => '{{text}}',
            'priority' => 0,
            'is_active' => true,
        ]);
    }
}
