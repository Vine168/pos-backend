@props(['label', 'help' => null])
<label class="field">
    <span class="label">{{ $label }}</span>
    <div class="affix" @error('phone') data-invalid @enderror>
        <span>+855</span>
        <input class="num" type="tel" inputmode="tel" autocomplete="tel-national" wire:model="phone" placeholder="12 345 678" @error('phone') aria-invalid="true" @enderror>
    </div>
    @if ($help) <span class="help">{{ $help }}</span> @endif
    @error('phone') <span class="error" role="alert">{{ $message }}</span> @enderror
</label>
