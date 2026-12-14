<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Staff\Pages;

use App\Filament\Office\Resources\Staff\StaffResource;
use App\Models\Branch;
use App\Models\Staff;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** BO-Staff: everyone who signs in on the POS, then what each role may do. */
class ManageStaff extends ManageRecords
{
    protected static string $resource = StaffResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('office.nav.staff');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $people = Staff::query()->count();
        $branches = Branch::query()->count();

        return __('staff.summary', [
            'people' => trans_choice('staff.people', $people, ['n' => $people]),
            'branches' => trans_choice('staff.branches', $branches, ['n' => $branches]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('staff.add'))->icon(Heroicon::Plus)];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
            View::make('pos.office.staff.permissions'),
        ]);
    }
}
