<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AuditLogs;

use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every recorded action on the platform, newest first. Read only. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'audit-log';

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.audit');
    }

    public static function getModelLabel(): string
    {
        return __('admin.audit.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.audit');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['tenant:id,name', 'actor']))
            ->defaultSort('id', 'desc')
            ->searchPlaceholder(__('admin.audit.search'))
            ->columns([
                TextColumn::make('created_at')->label(__('admin.audit.when'))->dateTime('j M Y H:i', timezone: 'Asia/Phnom_Penh')->color('gray'),
                TextColumn::make('tenant.name')->label(__('admin.clients.client'))->placeholder(__('admin.audit.platform'))
                    ->url(fn (AuditLog $record): ?string => $record->tenant_id !== null ? TenantResource::getUrl('view', ['record' => $record->tenant_id]) : null),
                TextColumn::make('action')->label(__('admin.audit.action'))->fontFamily('mono')->searchable(),
                TextColumn::make('actor')->label(__('admin.audit.by'))
                    ->state(fn (AuditLog $record): string => (string) ($record->actor?->getAttribute('name') ?? '—')),
                TextColumn::make('subject_type')->label(__('admin.audit.subject'))
                    ->state(fn (AuditLog $record): string => $record->subject_type === null ? '—' : $record->subject_type.' #'.$record->subject_id)
                    ->color('gray'),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tenant_id')->label(__('admin.clients.client'))->relationship('tenant', 'name')->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
