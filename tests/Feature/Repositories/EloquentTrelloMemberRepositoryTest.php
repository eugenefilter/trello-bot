<?php

declare(strict_types=1);

namespace Tests\Feature\Repositories;

use App\Models\RoutingRule;
use App\Models\TrelloConnection;
use App\Models\TrelloList;
use App\Models\TrelloMember;
use App\Models\TrelloMemberBinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use Tests\TestCase;

class EloquentTrelloMemberRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private TrelloMemberRepositoryInterface $repository;

    private TrelloConnection $connection;

    private RoutingRule $rule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(TrelloMemberRepositoryInterface::class);
        $this->connection = TrelloConnection::factory()->create();

        $list = TrelloList::create([
            'connection_id' => $this->connection->id,
            'trello_list_id' => 'list-1',
            'board_id' => $this->connection->board_id,
            'name' => 'Backlog',
            'is_active' => true,
        ]);

        $this->rule = RoutingRule::create([
            'name' => 'Task',
            'command' => '/task',
            'target_list_id' => $list->id,
            'card_title_template' => 't',
            'card_description_template' => 'd',
            'priority' => 0,
            'is_active' => true,
            'ask_members' => true,
        ]);
    }

    public function test_returns_active_members_of_rule_board_ordered_by_name(): void
    {
        $this->makeMember('t-2', 'Bob');
        $this->makeMember('t-1', 'Ann');
        $this->makeMember('t-3', 'Gone', isActive: false);
        $other = TrelloConnection::factory()->create();
        TrelloMember::create(['connection_id' => $other->id, 'trello_member_id' => 'x', 'username' => 'x', 'full_name' => 'Other', 'is_active' => true]);

        $options = $this->repository->getOptionsForRule($this->rule->id);

        $this->assertSame(['Ann', 'Bob'], array_map(fn ($o) => $o->name, $options));
        $this->assertSame('t-1', $options[0]->trelloMemberId);
    }

    public function test_option_name_falls_back_to_username(): void
    {
        $this->makeMember('t-1', '', username: 'ann_u');

        $this->assertSame('ann_u', $this->repository->getOptionsForRule($this->rule->id)[0]->name);
    }

    public function test_finds_bound_member_by_telegram_user(): void
    {
        $member = $this->makeMember('t-1', 'Ann');
        TrelloMemberBinding::create(['trello_member_id' => $member->id, 'telegram_user_id' => 555, 'telegram_username' => 'ann', 'telegram_full_name' => 'Ann']);

        $this->assertSame($member->id, $this->repository->findIdByTelegramUserId(555));
        $this->assertNull($this->repository->findIdByTelegramUserId(1));
    }

    public function test_maps_db_ids_to_trello_ids(): void
    {
        $a = $this->makeMember('t-1', 'Ann');
        $b = $this->makeMember('t-2', 'Bob');

        $this->assertEqualsCanonicalizing(['t-1', 't-2'], $this->repository->findTrelloIds([$a->id, $b->id]));
        $this->assertSame([], $this->repository->findTrelloIds([]));
    }

    private function makeMember(string $trelloId, string $name, bool $isActive = true, string $username = 'user'): TrelloMember
    {
        return TrelloMember::create([
            'connection_id' => $this->connection->id,
            'trello_member_id' => $trelloId,
            'username' => $username,
            'full_name' => $name,
            'is_active' => $isActive,
        ]);
    }
}
