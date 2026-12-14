@php
    use App\Models\User;
    use Filament\Support\Icons\Heroicon as H;

    $user = auth()->user();
    $limit = $user instanceof User && $user->tenant !== null ? $user->tenant->cashier_discount_limit_bp : 1000;
    $pct = rtrim(rtrim(number_format($limit / 100, 2), '0'), '.');
    // What the app enforces for each role (BO-Staff). yes / no / pin = a manager approves on the device.
    $rows = [
        'sell' => ['yes', 'yes', 'yes', 'yes', 'no'],
        'discount' => [__('staff.perm.any'), __('staff.perm.any'), __('staff.perm.up_to', ['pct' => $pct]), 'pin', 'no'],
        'refund' => ['yes', 'yes', 'pin', 'pin', 'no'],
        'close_shift' => ['yes', 'yes', 'yes', 'no', 'no'],
        'reports' => ['yes', 'yes', 'no', 'no', 'no'],
        'products' => ['yes', 'yes', 'no', 'no', 'no'],
        'staff' => ['yes', 'no', 'no', 'no', 'no'],
        'billing' => ['yes', 'no', 'no', 'no', 'no'],
    ];
    $roles = ['owner', 'manager', 'cashier', 'waiter', 'kitchen'];
@endphp

<div class="pos">
    <section class="card" style="overflow-x:auto" aria-labelledby="perm-title">
        <div style="padding:16px 20px">
            <h2 id="perm-title" class="pos-card-title" style="margin:0">{{ __('staff.perm.title') }}</h2>
        </div>
        <table class="t" style="min-width:640px">
            <thead>
                <tr>
                    <th scope="col">{{ __('staff.perm.permission') }}</th>
                    @foreach ($roles as $role)
                        <th scope="col">{{ __('staff.roles.'.$role) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $key => $cells)
                    <tr>
                        <th scope="row" style="font-weight:600;text-align:start">{{ __('staff.perm.'.$key) }}</th>
                        @foreach ($cells as $cell)
                            <td>
                                @switch($cell)
                                    @case('yes')
                                        <span class="badge badge-sm b-success"><x-filament::icon :icon="H::Check" class="pos-ic14" />{{ __('staff.perm.yes') }}</span>
                                        @break
                                    @case('no')
                                        <span class="muted">{{ __('staff.perm.no') }}</span>
                                        @break
                                    @case('pin')
                                        <span class="badge badge-sm b-warning"><x-filament::icon :icon="H::OutlinedKey" class="pos-ic14" />{{ __('staff.perm.pin') }}</span>
                                        @break
                                    @default
                                        <span class="badge badge-sm b-info">{{ $cell }}</span>
                                @endswitch
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted" style="margin:0;padding:12px 20px 16px;font-size:13px">{{ __('staff.perm.note') }}</p>
    </section>
</div>
