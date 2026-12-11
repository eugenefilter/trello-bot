<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use TelegramBot\Contracts\TelegramAdapterInterface;
use TelegramBot\Contracts\TelegramMessageRepositoryInterface;
use TelegramBot\Contracts\TrelloMemberRepositoryInterface;
use TelegramBot\Contracts\UpdateParserInterface;
use TelegramBot\DTOs\MemberPickSession;
use TelegramBot\DTOs\RoutingRuleData;
use TelegramBot\DTOs\TelegramMessageDTO;
use TelegramBot\DTOs\TrelloMemberOption;
use TelegramBot\Services\MemberPickerService;
use TelegramBot\Services\MemberPickSessionStore;
use Tests\TestCase;

class MemberPickerServiceTest extends TestCase
{
    private MockInterface $telegram;

    private MockInterface $parser;

    private MockInterface $messages;

    private MockInterface $members;

    private MemberPickSessionStore $sessions;

    private MemberPickerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = Mockery::mock(TelegramAdapterInterface::class);
        $this->parser = Mockery::mock(UpdateParserInterface::class);
        $this->messages = Mockery::mock(TelegramMessageRepositoryInterface::class);
        $this->members = Mockery::mock(TrelloMemberRepositoryInterface::class);
        $this->sessions = new MemberPickSessionStore;

        $this->service = new MemberPickerService(
            $this->telegram,
            $this->parser,
            $this->messages,
            $this->members,
            $this->sessions,
        );
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Показывает кнопки участников (кроме уже заданных в правиле) и кнопки «Создать»/«Отмена».
     */
    public function test_ask_sends_member_buttons_without_rule_members(): void
    {
        $this->expectMessage(userId: 555);
        $this->members->shouldReceive('getOptionsForRule')->with(5)->andReturn($this->makeOptions());
        $this->members->shouldReceive('findIdByTelegramUserId')->with(555)->andReturn(null);
        $this->messages->shouldReceive('markSkipped')->once()->with(10, 'Показан выбор участников');

        $this->telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(function (string $chatId, string $text, array $options) {
                $keyboard = json_decode($options['reply_markup'], true)['inline_keyboard'];

                return $chatId === '100'
                    && count($keyboard) === 2
                    && $keyboard[0][0]['text'] === 'Ann'
                    && $keyboard[0][0]['callback_data'] === 'pick_member:10_1'
                    && $keyboard[0][1]['text'] === 'Bob'
                    && $keyboard[0][1]['callback_data'] === 'pick_member:10_2'
                    && $keyboard[1][0]['callback_data'] === 'pick_members_done:10'
                    && $keyboard[1][1]['callback_data'] === 'pick_list_cancel:10';
            });

        $result = $this->service->ask(10, $this->makeRule(memberIds: ['t-3']), 4);

        $this->assertTrue($result);
        $session = $this->sessions->get(10);
        $this->assertSame(5, $session->ruleId);
        $this->assertSame(4, $session->listOptionId);
        $this->assertSame([], $session->selectedIds);
    }

    /**
     * Автор, привязанный к участнику Trello, выбран заранее.
     */
    public function test_ask_preselects_bound_author(): void
    {
        $this->expectMessage(userId: 555);
        $this->members->shouldReceive('getOptionsForRule')->andReturn($this->makeOptions());
        $this->members->shouldReceive('findIdByTelegramUserId')->with(555)->andReturn(2);
        $this->messages->shouldReceive('markSkipped');

        $this->telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(function (string $chatId, string $text, array $options) {
                $keyboard = json_decode($options['reply_markup'], true)['inline_keyboard'];

                return $keyboard[0][0]['text'] === 'Ann' && $keyboard[0][1]['text'] === '✅ Bob';
            });

        $this->service->ask(10, $this->makeRule(), null);

        $this->assertSame([2], $this->sessions->get(10)->selectedIds);
    }

    /**
     * Нет доступных участников → пикер не показывается, вызывающий создаёт карточку сразу.
     */
    public function test_ask_returns_false_when_no_members_available(): void
    {
        $this->expectMessage(userId: 555);
        $this->members->shouldReceive('getOptionsForRule')->andReturn([]);
        $this->telegram->shouldNotReceive('sendMessage');

        $this->assertFalse($this->service->ask(10, $this->makeRule(), null));
        $this->assertNull($this->sessions->get(10));
    }

    /**
     * Клавиатура помечает выбранных участников галочкой.
     */
    public function test_keyboard_marks_selected_members(): void
    {
        $this->members->shouldReceive('getOptionsForRule')->andReturn($this->makeOptions());

        $keyboard = $this->service->buildKeyboard(10, $this->makeRule(memberIds: ['t-3']), new MemberPickSession(5, null, [1]), 'ru');

        $this->assertSame('✅ Ann', $keyboard[0][0]['text']);
        $this->assertSame('Bob', $keyboard[0][1]['text']);
        $this->assertSame('✔️ Создать', $keyboard[1][0]['text']);
    }

    private function expectMessage(int $userId): void
    {
        $this->messages->shouldReceive('getPayload')->with(10)->andReturn([]);
        $this->parser->shouldReceive('parse')->andReturn(new TelegramMessageDTO(
            messageType: 'command',
            text: '/task text',
            caption: null,
            photos: [],
            documents: [],
            userId: $userId,
            chatId: '100',
            chatType: 'group',
            command: '/task',
            username: 'u',
            firstName: 'U',
            sentAt: new DateTimeImmutable,
            languageCode: 'ru',
        ));
    }

    /**
     * @return TrelloMemberOption[]
     */
    private function makeOptions(): array
    {
        return [
            new TrelloMemberOption(id: 1, trelloMemberId: 't-1', name: 'Ann'),
            new TrelloMemberOption(id: 2, trelloMemberId: 't-2', name: 'Bob'),
            new TrelloMemberOption(id: 3, trelloMemberId: 't-3', name: 'Fixed'),
        ];
    }

    /**
     * @param  string[]  $memberIds
     */
    private function makeRule(array $memberIds = []): RoutingRuleData
    {
        return new RoutingRuleData(
            id: 5,
            chatId: null,
            chatType: null,
            command: '/task',
            hasPhoto: null,
            isForwarded: null,
            trelloListId: 'list-a',
            listName: 'A',
            labelIds: [],
            memberIds: $memberIds,
            cardTitleTemplate: '{{text}}',
            cardDescriptionTemplate: '{{text}}',
            priority: 0,
            askMembers: true,
        );
    }
}
