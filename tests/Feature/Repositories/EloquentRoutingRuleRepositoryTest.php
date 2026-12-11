<?php

declare(strict_types=1);

namespace Tests\Feature\Repositories;

use App\Models\RoutingRule;
use App\Models\TrelloConnection;
use App\Models\TrelloList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use TelegramBot\Contracts\RoutingRuleRepositoryInterface;
use TelegramBot\DTOs\TrelloListOption;
use Tests\TestCase;

class EloquentRoutingRuleRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private RoutingRuleRepositoryInterface $repository;

    private TrelloConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(RoutingRuleRepositoryInterface::class);
        $this->connection = TrelloConnection::factory()->create();
    }

    public function test_rule_exposes_ask_members_flag(): void
    {
        $backlog = $this->makeList('Backlog');
        $rule = $this->makeRule($backlog, ['ask_members' => true]);

        $this->assertTrue($this->repository->getRuleById($rule->id)->askMembers);
        $this->assertTrue($this->repository->getActiveRules()[0]->askMembers);
    }

    public function test_rule_without_list_picker_has_no_picker_lists(): void
    {
        $backlog = $this->makeList('Backlog');
        $this->makeRule($backlog, ['ask_list' => false]);

        $rules = $this->repository->getActiveRules();

        $this->assertCount(1, $rules);
        $this->assertSame([], $rules[0]->pickerLists);
    }

    public function test_rule_with_list_picker_offers_all_active_lists_of_board(): void
    {
        $backlog = $this->makeList('Backlog');
        $progress = $this->makeList('In progress');
        $this->makeList('Archived', isActive: false);
        $otherConnection = TrelloConnection::factory()->create();
        TrelloList::create([
            'connection_id' => $otherConnection->id,
            'trello_list_id' => 'other-list',
            'board_id' => $otherConnection->board_id,
            'name' => 'Other board list',
            'is_active' => true,
        ]);

        $this->makeRule($backlog, ['ask_list' => true]);

        $pickerLists = $this->repository->getActiveRules()[0]->pickerLists;

        $this->assertEquals([
            new TrelloListOption(id: $backlog->id, trelloListId: $backlog->trello_list_id, name: 'Backlog'),
            new TrelloListOption(id: $progress->id, trelloListId: $progress->trello_list_id, name: 'In progress'),
        ], $pickerLists);
    }

    public function test_rule_with_list_picker_offers_only_selected_lists(): void
    {
        $backlog = $this->makeList('Backlog');
        $this->makeList('In progress');
        $done = $this->makeList('Done');

        $rule = $this->makeRule($backlog, [
            'ask_list' => true,
            'picker_list_ids' => [$done->id, $backlog->id],
        ]);

        $pickerLists = $this->repository->getRuleById($rule->id)->pickerLists;

        $this->assertSame(['Backlog', 'Done'], array_map(fn (TrelloListOption $option) => $option->name, $pickerLists));
    }

    private function makeList(string $name, bool $isActive = true): TrelloList
    {
        return TrelloList::create([
            'connection_id' => $this->connection->id,
            'trello_list_id' => 'list-'.str()->slug($name),
            'board_id' => $this->connection->board_id,
            'name' => $name,
            'is_active' => $isActive,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeRule(TrelloList $targetList, array $attributes = []): RoutingRule
    {
        return RoutingRule::create([
            'name' => 'Task',
            'command' => '/task',
            'target_list_id' => $targetList->id,
            'card_title_template' => '{{text_preview}}',
            'card_description_template' => '{{text}}',
            'priority' => 0,
            'is_active' => true,
            ...$attributes,
        ]);
    }
}
