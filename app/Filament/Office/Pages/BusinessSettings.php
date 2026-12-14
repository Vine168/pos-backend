<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\Module;
use App\Enums\RoundingMode;
use App\Filament\Office\Clusters\SettingsCluster;
use App\Filament\Support\Fields;
use App\Models\Tenant;
use App\Models\User;
use BackedEnum;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The owner's shop settings (the current tenant). Modules are read-only: they come with the plan.
 *
 * @property-read Schema $form
 */
class BusinessSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'business';

    protected static ?string $cluster = SettingsCluster::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('office.settings.title');
    }

    public function getTitle(): string
    {
        return __('office.settings.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner();
    }

    public function mount(): void
    {
        $this->form->fill($this->tenant()->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->model($this->tenant())
            ->statePath('data')
            ->components([
                Section::make(__('office.settings.general'))->schema([
                    TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
                    Select::make('business_type')->label(Fields::label('business_type'))->options(BusinessType::class)->required(),
                    Select::make('locale')->label(Fields::label('locale'))->options(['km' => 'ខ្មែរ', 'en' => 'English'])->required(),
                    Select::make('timezone')->label(Fields::label('timezone'))
                        ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                        ->searchable()->required(),
                ])->columns(2),
                Section::make(__('office.settings.money'))->schema([
                    Select::make('default_currency')->label(Fields::label('default_currency'))->options(Currency::class)->required(),
                    Select::make('khr_rounding_unit')->label(Fields::label('khr_rounding_unit'))
                        ->options([1 => '៛1', 100 => '៛100', 500 => '៛500', 1000 => '៛1,000'])->required(),
                    Select::make('khr_rounding_mode')->label(Fields::label('khr_rounding_mode'))->options(RoundingMode::class)->required(),
                    Fields::percent('tax_rate_bp', 'tax_rate'),
                    Toggle::make('tax_inclusive')->label(Fields::label('tax_inclusive')),
                    Fields::percent('service_charge_bp', 'service_charge'),
                    Fields::percent('cashier_discount_limit_bp', 'cashier_discount_limit'),
                ])->columns(2),
                Section::make(__('office.settings.tax_identity'))
                    ->description(__('office.settings.tax_identity_help'))
                    ->schema([
                        TextInput::make('vat_tin')->label(Fields::label('vat_tin'))->maxLength(32)->regex('/^[A-Za-z0-9\-]+$/')->placeholder('K001-123456789'),
                        Fields::translatable('legal_name', required: false),
                        Textarea::make('tax_address')->label(Fields::label('tax_address'))->rows(2)->maxLength(500),
                    ]),
                Section::make(Fields::label('modules'))->schema([
                    TextEntry::make('modules')->hiddenLabel()
                        ->state(fn (): array => array_map(fn (string $m): string => Module::tryFrom($m)?->label() ?? $m, $this->tenant()->modules))
                        ->badge()
                        ->helperText(__('office.settings.modules_hint')),
                ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        unset($data['modules']);

        $this->tenant()->update($data);

        Notification::make()->title(__('office.settings.saved'))->success()->send();
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
