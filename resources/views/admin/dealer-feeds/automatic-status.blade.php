@php
    $automatic = $source->last_automatic_sync;
    $state = $automatic['state'] ?? null;
    [$label, $color] = match ($state) {
        'unchanged' => ['Fără modificări', 'text-emerald-800 dark:text-emerald-300'],
        'applied' => ['Modificări aplicate', 'text-emerald-800 dark:text-emerald-300'],
        'partial' => [isset($automatic['run_id']) ? 'Sincronizare parțială' : 'Verificare parțială, fără modificări aplicate', 'text-amber-800 dark:text-amber-300'],
        'deferred' => ['Amânată 5 minute', 'text-amber-800 dark:text-amber-300'],
        'skipped' => ['Neefectuată', 'text-amber-800 dark:text-amber-300'],
        'blocked' => ['Sincronizare blocată', 'text-red-700 dark:text-red-300'],
        'error' => ['Eroare de verificare', 'text-red-700 dark:text-red-300'],
        default => ['Nicio verificare automată înregistrată', 'text-slate-600'],
    };
@endphp
<div class="mt-1 space-y-1 text-sm text-slate-700">
    <p>
        @if ($automatic)
            Automat · <time datetime="{{ $automatic['at'] }}">{{ \Illuminate\Support\Carbon::parse($automatic['at'])->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</time> ·
        @endif
        <span class="font-semibold {{ $color }}">{{ $label }}</span>
        @isset($automatic['total'])
            · {{ $automatic['total'] }} verificate
            @if ($automatic['blocked']) · {{ $automatic['blocked'] }} blocate @endif
            @if (!empty($automatic['counts']['skipped'])) · {{ $automatic['counts']['skipped'] }} omise @endif
        @endisset
    </p>
    @if (!empty($automatic['reason']))
        <p class="break-words">{{ $automatic['reason'] }}</p>
    @endif
    @if (!empty($automatic['counts']['deferred']))
        <p>{{ $automatic['counts']['deferred'] }} retrageri sau mutări în Coș amânate până la o verificare fără blocaje.</p>
    @endif
    @if (!$eligible)
        <p class="text-amber-800 dark:text-amber-300">Sursa nu intră în programul automat. Verifică dacă dealerul este activ și are anunțuri importate eligibile.</p>
    @endif
    @if (!empty($automatic['counts']) && $state !== 'unchanged')
        <details>
            <summary class="cursor-pointer font-semibold">Detalii verificare</summary>
            @include('admin.dealer-feeds.sync-counts', ['counts' => $automatic['counts']])
            @if ($automatic['counts']['new'] || $automatic['counts']['galleries'])
                <p>Procesarea fotografiilor se verifică separat în pagina sursei.</p>
            @endif
        </details>
    @endif
</div>
