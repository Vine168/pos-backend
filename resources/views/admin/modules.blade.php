{{-- Admin-Plans: modules. --}}
<div class="pos">
    <section class="card" style="overflow-x:auto">
        <div class="card-pad stack" style="gap:2px">
            <h3 class="pos-card-title" style="margin:0">{{ __('admin.plans.modules') }}</h3>
            <span class="muted" style="font-size:14px">{{ __('admin.plans.modules_help') }}</span>
        </div>
        <table class="t">
            <thead><tr><th>{{ __('admin.plans.module') }}</th><th>{{ __('admin.plans.available_on') }}</th><th class="r">{{ __('admin.plans.clients') }}</th></tr></thead>
            <tbody>
                @foreach ($modules as $row)
                    <tr>
                        <td><b>{{ $row['module']->label() }}</b><div class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$row['module']->value) }}</div></td>
                        <td>{{ $row['plans'] === [] ? __('admin.plans.no_plan') : implode(', ', $row['plans']) }}</td>
                        <td class="r num">{{ number_format($row['clients']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
