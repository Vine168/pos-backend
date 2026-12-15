<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\TelegramSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramClient;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use RuntimeException;

/**
 * Admin-Support "Reply": the answer goes to the shop's Telegram chats (the ones
 * it set up for the daily summary; the platform bot is already in them), is kept
 * on the ticket, and the ticket waits for the client.
 */
final readonly class ReplyToTicket
{
    public function __construct(private TelegramClient $telegram, private TenantContext $tenancy, private AuditLogger $audit) {}

    /** @return list<string> the shop's chats a reply can go to */
    public function chats(SupportTicket $ticket): array
    {
        if (! $this->telegram->isConfigured()) {
            return [];
        }

        return $this->tenancy->run($ticket->tenant_id, fn (): array => TelegramSetting::query()
            ->where('enabled', true)->whereNotNull('chat_id')->distinct()->orderBy('chat_id')->pluck('chat_id')
            ->map(fn ($id): string => (string) $id)->filter()->values()->all());
    }

    /**
     * @return int how many chats got it
     *
     * @throws RuntimeException when there is no chat or Telegram refuses every one
     */
    public function handle(SupportTicket $ticket, User $admin, string $text): int
    {
        $chats = $this->chats($ticket);
        if ($chats === []) {
            throw new RuntimeException('The shop has no Telegram chat to reply to.');
        }

        $message = '<b>'.e(__('admin.support.reply_heading', ['subject' => $ticket->subject], $ticket->tenant->locale ?? 'km')).'</b>'
            ."\n\n".e($text);

        $sent = 0;
        foreach ($chats as $chat) {
            try {
                $this->telegram->sendMessage($chat, $message);
                $sent++;
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        if ($sent === 0) {
            throw new RuntimeException('Telegram did not take the reply.');
        }

        $replies = $ticket->meta['replies'] ?? [];
        $replies[] = ['by' => $admin->name, 'at' => Date::now()->toIso8601String(), 'text' => $text, 'chats' => $sent];
        $ticket->update([
            'meta' => [...($ticket->meta ?? []), 'replies' => $replies],
            'status' => $ticket->status === SupportTicketStatus::Solved ? SupportTicketStatus::Solved : SupportTicketStatus::Waiting,
        ]);

        $this->tenancy->run($ticket->tenant_id, fn () => $this->audit->log('support.replied', $ticket, $admin, ['chats' => $sent]));

        return $sent;
    }
}
