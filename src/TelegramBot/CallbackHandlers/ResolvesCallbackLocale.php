<?php

declare(strict_types=1);

namespace TelegramBot\CallbackHandlers;

trait ResolvesCallbackLocale
{
    private function resolveLocale(?string $languageCode): string
    {
        return in_array($languageCode, ['en', 'ru', 'uk', 'pl'], strict: true)
            ? $languageCode
            : 'en';
    }
}
