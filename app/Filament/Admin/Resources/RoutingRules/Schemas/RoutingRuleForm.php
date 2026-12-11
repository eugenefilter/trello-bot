<?php

namespace App\Filament\Admin\Resources\RoutingRules\Schemas;

use App\Models\RoutingRule;
use App\Models\TrelloLabel;
use App\Models\TrelloList;
use App\Models\TrelloMember;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class RoutingRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Основное')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Название правила')
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('priority')
                            ->label('Приоритет')
                            ->numeric()
                            ->default(0)
                            ->helperText('Больше = выше приоритет'),
                        Toggle::make('is_active')
                            ->label('Активно')
                            ->default(true)
                            ->inline(false),
                    ]),

                Section::make('Условия срабатывания')
                    ->columns(2)
                    ->description('Все поля опциональны. Пустое поле = любое значение.')
                    ->schema([
                        TextInput::make('telegram_chat_id')
                            ->label('Telegram Chat ID')
                            ->numeric()
                            ->default(null),
                        Select::make('chat_type')
                            ->label('Тип чата')
                            ->options([
                                'private' => 'Личный (private)',
                                'group' => 'Группа (group)',
                                'supergroup' => 'Супергруппа (supergroup)',
                            ])
                            ->placeholder('Любой тип')
                            ->default(null),
                        Select::make('command')
                            ->label('Команда')
                            ->searchable()
                            ->options(fn (): array => self::existingCommands())
                            ->getSearchResultsUsing(fn (string $search): array => self::searchCommands($search))
                            ->getOptionLabelUsing(fn (?string $value): ?string => $value)
                            ->placeholder('Любая команда')
                            ->searchPrompt('Введите команду, например /task')
                            ->helperText('Выберите из используемых или введите новую.')
                            ->default(null),
                        TextInput::make('keyword')
                            ->label('Ключевое слово')
                            ->default(null),
                        Select::make('has_photo')
                            ->label('Наличие фото')
                            ->options([
                                '1' => 'Только с фото',
                                '0' => 'Только без фото',
                            ])
                            ->placeholder('Не важно (любое)')
                            ->default(null),
                        Select::make('is_forwarded')
                            ->label('Пересланное сообщение')
                            ->options([
                                '1' => 'Только пересланные',
                                '0' => 'Только прямые',
                            ])
                            ->placeholder('Не важно (любое)')
                            ->default(null),
                    ]),

                Section::make('Действие')
                    ->columns(2)
                    ->schema([
                        Select::make('target_list_id')
                            ->label('Целевой список Trello')
                            ->options(
                                TrelloList::where('is_active', true)
                                    ->with('connection')
                                    ->get()
                                    ->mapWithKeys(fn (TrelloList $list) => [
                                        $list->id => "{$list->name} [{$list->connection->name}]",
                                    ])
                            )
                            ->searchable()
                            ->required()
                            ->helperText('Колонка по умолчанию. Если включён выбор колонки — определяет доску, колонки которой предлагаются.')
                            ->columnSpanFull(),
                        Toggle::make('ask_list')
                            ->label('Спрашивать колонку')
                            ->helperText('Бот покажет кнопки с колонками, карточка создастся в выбранной.')
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),
                        Select::make('picker_list_ids')
                            ->label('Колонки для выбора')
                            ->multiple()
                            ->options(
                                TrelloList::where('is_active', true)
                                    ->with('connection')
                                    ->get()
                                    ->mapWithKeys(fn (TrelloList $list) => [
                                        $list->id => "{$list->name} [{$list->connection->name}]",
                                    ])
                            )
                            ->placeholder('Все колонки доски')
                            ->helperText('Пусто = все активные колонки доски.')
                            ->visible(fn (Get $get): bool => (bool) $get('ask_list'))
                            ->default([])
                            ->columnSpanFull(),
                        Toggle::make('ask_members')
                            ->label('Спрашивать участников')
                            ->helperText('Автор сообщения выберет, кого добавить в карточку. Участники, заданные ниже, добавляются всегда.')
                            ->default(false)
                            ->columnSpanFull(),
                        Select::make('label_ids')
                            ->label('Метки Trello')
                            ->multiple()
                            ->options(
                                TrelloLabel::where('is_active', true)
                                    ->get()
                                    ->mapWithKeys(fn (TrelloLabel $label) => [
                                        $label->trello_label_id => $label->name
                                            ? "{$label->name} ({$label->color})"
                                            : $label->color,
                                    ])
                            )
                            ->default([]),
                        Select::make('member_ids')
                            ->label('Участники Trello')
                            ->multiple()
                            ->options(
                                TrelloMember::where('is_active', true)
                                    ->get()
                                    ->mapWithKeys(fn (TrelloMember $member) => [
                                        $member->trello_member_id => "{$member->full_name} (@{$member->username})",
                                    ])
                            )
                            ->default([]),
                    ]),

                Section::make('Шаблоны карточки')
                    ->schema([
                        TextInput::make('card_title_template')
                            ->label('Заголовок карточки')
                            ->required()
                            ->helperText('Переменные: {{first_name}}, {{username}}, {{text_preview}}, {{date}}, {{time}}')
                            ->columnSpanFull(),
                        Textarea::make('card_description_template')
                            ->label('Описание карточки')
                            ->required()
                            ->rows(6)
                            ->helperText('Переменные: {{first_name}}, {{username}}, {{user_id}}, {{text}}, {{text_preview}}, {{date}}, {{time}}, {{chat_type}}')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Команды, уже используемые в правилах.
     *
     * @return array<string, string>
     */
    private static function existingCommands(): array
    {
        return RoutingRule::query()
            ->whereNotNull('command')
            ->distinct()
            ->orderBy('command')
            ->pluck('command', 'command')
            ->all();
    }

    /**
     * Подходящие существующие команды плюс введённая как новая (с добавленным "/").
     *
     * @return array<string, string>
     */
    private static function searchCommands(string $search): array
    {
        $typed = '/'.ltrim(trim($search), '/');

        $results = array_filter(
            self::existingCommands(),
            fn (string $command): bool => str_contains($command, ltrim($typed, '/')),
        );

        if ($typed !== '/' && ! isset($results[$typed])) {
            $results[$typed] = $typed;
        }

        return $results;
    }
}
