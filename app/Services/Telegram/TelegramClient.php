<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends messages with the platform's Telegram bot (Bot API sendMessage).
 */
final class TelegramClient
{
    public function isConfigured(): bool
    {
        return (string) config('services.telegram.bot_token') !== '';
    }

    /**
     * @throws RuntimeException when the bot is not configured or Telegram refuses the message
     */
    public function sendMessage(string $chatId, string $html): void
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN is not set.');
        }

        try {
            Http::baseUrl((string) config('services.telegram.api_url'))
                ->timeout(10)
                ->retry(2, 500, throw: false)
                ->asJson()
                ->post("/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $html,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ])
                ->throw();
        } catch (RequestException|ConnectionException $e) {
            // Never let the token (part of the URL) reach logs or the UI.
            throw new RuntimeException('Telegram did not accept the message: '.str_replace($token, '***', $e->getMessage()));
        }
    }
}
