<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use Mockery;
use Mockery\MockInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\DTOs\TelegramCallbackDTO;
use TelegramBot\Services\PickerAuthorizer;
use Tests\TestCase;

class PickerAuthorizerTest extends TestCase
{
    private MockInterface $repository;

    private PickerAuthorizer $authorizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(TelegramMessageRepositoryInterface::class);
        $this->authorizer = new PickerAuthorizer($this->repository);
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    public function test_author_of_original_message_is_allowed(): void
    {
        $this->repository->shouldReceive('getPayload')->with(10)->andReturn(['message' => ['from' => ['id' => 555]]]);

        $this->assertTrue($this->authorizer->isAuthor($this->makeDto(555), 10));
    }

    public function test_other_user_is_denied(): void
    {
        $this->repository->shouldReceive('getPayload')->with(10)->andReturn(['message' => ['from' => ['id' => 555]]]);

        $this->assertFalse($this->authorizer->isAuthor($this->makeDto(777), 10));
    }

    public function test_unknown_callback_user_is_denied(): void
    {
        $this->repository->shouldReceive('getPayload')->with(10)->andReturn(['message' => ['from' => ['id' => 555]]]);

        $this->assertFalse($this->authorizer->isAuthor($this->makeDto(null), 10));
    }

    public function test_payload_without_author_denies(): void
    {
        $this->repository->shouldReceive('getPayload')->with(10)->andReturn([]);

        $this->assertFalse($this->authorizer->isAuthor($this->makeDto(555), 10));
    }

    private function makeDto(?int $userId): TelegramCallbackDTO
    {
        return new TelegramCallbackDTO('cq', '100', 42, 'x:1', 'ru', $userId);
    }
}
