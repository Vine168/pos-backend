<?php

declare(strict_types=1);

namespace App\Filament\Office\Widgets;

use App\Actions\Onboarding\SavePrinter;
use App\Enums\PrinterConnection;
use App\Enums\PrinterRole;
use App\Filament\Support\Fields;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\Printer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * BO-Branches: receipt and kitchen printers per branch. Devices print through
 * their own print dialog, so this list says which printer to set up where;
 * the server cannot see paper or connection state.
 */
class BranchPrinters extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Printer::query()
                ->with('branch:id,name')
                ->when(OfficeBranch::id() !== null, fn (Builder $q) => $q->where('branch_id', OfficeBranch::id()))
                ->orderBy('branch_id')->orderBy('name'))
            ->heading(__('branches.printer.heading'))
            ->description(__('branches.printer.note'))
            ->paginated(false)
            ->emptyStateHeading(__('branches.printer.empty'))
            ->emptyStateIcon(Heroicon::OutlinedPrinter)
            ->headerActions([
                $this->saveAction('addPrinter')->label(__('branches.printer.add'))->icon(Heroicon::Plus)->color('gray'),
            ])
            ->columns([
                TextColumn::make('name')->label(__('branches.printer.printer'))->weight('semibold'),
                TextColumn::make('where')->label(__('branches.printer.where'))
                    ->state(fn (Printer $record): string => collect([
                        $record->branch->name ?? '',
                        $record->connection->label().($record->address ? ' '.$record->address : ''),
                        $record->paper_width.' mm',
                    ])->filter()->join(' · ')),
                TextColumn::make('prints')->label(__('branches.printer.prints')),
                TextColumn::make('active')->label(Fields::label('status'))->badge()
                    ->state(fn (Printer $record): string => $record->active ? __('branches.printer.in_use') : __('branches.printer.off'))
                    ->color(fn (Printer $record): string => $record->active ? 'success' : 'gray')
                    ->icon(fn (Printer $record): Heroicon => $record->active ? Heroicon::Check : Heroicon::OutlinedPauseCircle),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->saveAction('editPrinter')->label(__('filament-actions::edit.single.label'))->icon(Heroicon::PencilSquare)
                        ->fillForm(fn (Printer $record): array => [
                            'branch_id' => $record->branch_id,
                            'name' => $record->name,
                            'connection' => $record->connection->value,
                            'address' => $record->address,
                            'paper_width' => (string) $record->paper_width,
                            'prints' => $record->prints->value,
                            'auto_print' => $record->auto_print,
                            'active' => $record->active,
                        ]),
                    DeleteAction::make()->successNotificationTitle(__('branches.printer.deleted')),
                ])->label(__('branches.device.more'))->icon(Heroicon::EllipsisHorizontal)->iconButton(),
            ]);
    }

    private function saveAction(string $name): Action
    {
        return Action::make($name)
            ->modalHeading(fn (?Printer $record): string => $record->name ?? __('branches.printer.add'))
            ->modalWidth('lg')
            ->schema([
                Select::make('branch_id')->label(Fields::label('branch'))
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => OfficeBranch::id() ?? (Branch::query()->count() === 1 ? Branch::query()->value('id') : null))
                    ->required(),
                TextInput::make('name')->label(Fields::label('name'))->placeholder('XP-58')->required()->maxLength(255),
                Grid::make(2)->schema([
                    Select::make('connection')->label(__('branches.printer.connection'))
                        ->options(PrinterConnection::class)->default(PrinterConnection::Wifi->value)->required()->live(),
                    TextInput::make('address')->label(__('branches.printer.address'))->placeholder('192.168.1.40')->maxLength(64)
                        ->visible(fn (Get $get): bool => in_array($this->enumValue($get('connection')), [PrinterConnection::Wifi->value], true)),
                ]),
                Grid::make(2)->schema([
                    Select::make('prints')->label(__('branches.printer.prints'))->options(PrinterRole::class)->default(PrinterRole::Receipts->value)->required(),
                    Radio::make('paper_width')->label(__('branches.printer.paper'))->options(['58' => '58 mm', '80' => '80 mm'])->default('58')->inline()->required(),
                ]),
                Toggle::make('auto_print')->label(__('branches.printer.auto_print'))->default(true),
                Toggle::make('active')->label(__('branches.printer.in_use'))->default(true),
            ])
            ->action(function (array $data, ?Printer $record): void {
                $branch = Branch::query()->findOrFail($data['branch_id']);
                $connection = PrinterConnection::from($this->enumValue($data['connection']));

                $printer = app(SavePrinter::class)->handle(
                    $branch,
                    (string) $data['name'],
                    $connection,
                    $connection === PrinterConnection::Wifi ? ($data['address'] ?? null) : null,
                    (int) $data['paper_width'],
                    PrinterRole::from($this->enumValue($data['prints'])),
                    (bool) ($data['auto_print'] ?? false),
                    $record,
                );
                $printer->forceFill(['active' => (bool) ($data['active'] ?? true)])->save();

                Notification::make()->success()->title(__('filament-actions::edit.single.notifications.saved.title'))->send();
            });
    }

    private function enumValue(mixed $value): string
    {
        return $value instanceof BackedEnum ? (string) $value->value : (string) $value;
    }
}
