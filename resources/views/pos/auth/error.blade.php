@if ($this->error)
    <span class="error" role="alert"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedExclamationCircle" />{{ $this->error }}</span>
@endif
