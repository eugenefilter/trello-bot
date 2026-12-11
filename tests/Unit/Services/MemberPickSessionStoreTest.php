<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\Services\MemberPickSessionStore;
use Tests\TestCase;

class MemberPickSessionStoreTest extends TestCase
{
    public function test_stores_and_returns_session(): void
    {
        $store = new MemberPickSessionStore;
        $store->put(10, new MemberPickSession(ruleId: 5, listOptionId: 4, selectedIds: [1, 2]));

        $session = $store->get(10);

        $this->assertSame(5, $session->ruleId);
        $this->assertSame(4, $session->listOptionId);
        $this->assertSame([1, 2], $session->selectedIds);
    }

    public function test_returns_null_for_unknown_or_forgotten_session(): void
    {
        $store = new MemberPickSessionStore;
        $this->assertNull($store->get(99));

        $store->put(10, new MemberPickSession(5, null, []));
        $store->forget(10);

        $this->assertNull($store->get(10));
    }

    public function test_toggle_adds_and_removes_member(): void
    {
        $session = new MemberPickSession(5, null, [1]);

        $added = $session->toggle(2);
        $removed = $added->toggle(1);

        $this->assertSame([1, 2], $added->selectedIds);
        $this->assertSame([2], $removed->selectedIds);
        $this->assertSame([1], $session->selectedIds);
    }
}
