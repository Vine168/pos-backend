@php($printers = $this->printers())
<div class="card stack" style="overflow:hidden">
    <div class="row between" style="padding:14px 16px;border-bottom:1px solid var(--color-line-default)">
        <span class="soft small">{{ __('onboarding.printer.search_note') }}</span>
        @unless ($addingPrinter)
            <button type="button" class="btn btn-secondary btn-sm" wire:click="$set('addingPrinter', true)"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Plus" />{{ __('onboarding.printer.add_ip') }}</button>
        @endunless
    </div>
    @forelse ($printers as $printer)
        <div class="row g12" style="padding:14px 16px;border-bottom:1px solid var(--color-neutral-soft)" wire:key="printer-{{ $printer->id }}">
            <span class="icon-box"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPrinter" /></span>
            <span class="stack grow">
                <span style="font-weight:600">{{ $printer->name }}</span>
                <span class="muted small num">{{ $printer->connection->label() }} {{ $printer->address }} · {{ __('onboarding.printer.mm', ['n' => $printer->paper_width]) }} · {{ $printer->prints->label() }}</span>
            </span>
            <span class="badge b-success"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" />{{ __('onboarding.printer.added') }}</span>
            <button type="button" class="btn btn-ghost btn-sm" wire:click="removePrinter({{ $printer->id }})">{{ __('onboarding.printer.remove') }}</button>
        </div>
    @empty
        @unless ($addingPrinter)
            <div style="padding:20px 16px" class="muted">{{ __('onboarding.printer.none') }}</div>
        @endunless
    @endforelse

    @if ($addingPrinter)
        <div class="stack g16" style="padding:16px;background:var(--color-bg-surface2)">
            <div class="grid2" style="gap:16px">
                <label class="field">
                    <span class="label">{{ __('onboarding.printer.name') }}</span>
                    <input class="input" wire:model="printerName" placeholder="EPSON TM-T82" @error('printerName') aria-invalid="true" @enderror>
                    @error('printerName') <span class="error" role="alert">{{ $message }}</span> @enderror
                </label>
                <label class="field">
                    <span class="label">{{ __('onboarding.printer.ip') }}</span>
                    <input class="input num" wire:model="printerIp" placeholder="192.168.1.40" inputmode="decimal" @error('printerIp') aria-invalid="true" @enderror>
                    @error('printerIp') <span class="error" role="alert">{{ $message }}</span> @enderror
                </label>
                <div class="field">
                    <span class="label">{{ __('onboarding.printer.paper') }}</span>
                    <div class="seg" role="radiogroup">
                        @foreach ([58, 80] as $w)
                            <button type="button" role="radio" class="num" aria-checked="{{ $paperWidth === $w ? 'true' : 'false' }}" wire:click="$set('paperWidth', {{ $w }})">{{ __('onboarding.printer.mm', ['n' => $w]) }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="field">
                    <span class="label">{{ __('onboarding.printer.use_for') }}</span>
                    <div class="seg" role="radiogroup">
                        @foreach (\App\Enums\PrinterRole::cases() as $role)
                            <button type="button" role="radio" aria-checked="{{ $printerRole === $role->value ? 'true' : 'false' }}" wire:click="$set('printerRole', '{{ $role->value }}')">{{ $role->label() }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
            <label class="row g12">
                <input type="checkbox" class="check" wire:model="autoPrint">
                <span class="stack"><span style="font-weight:600">{{ __('onboarding.printer.auto') }}</span><span class="muted small">{{ __('onboarding.printer.auto_help') }}</span></span>
            </label>
            <div class="row g12 end">
                <button type="button" class="btn btn-ghost" wire:click="$set('addingPrinter', false)">{{ __('onboarding.printer.cancel') }}</button>
                <button type="button" class="btn btn-primary" wire:click="addPrinter">{{ __('onboarding.printer.add') }}</button>
            </div>
        </div>
    @endif
</div>
