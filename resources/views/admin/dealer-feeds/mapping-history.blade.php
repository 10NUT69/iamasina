<section id="istoric-mapari" aria-labelledby="feed-mapping-history" class="scroll-mt-6 space-y-3">
    <h2 id="feed-mapping-history" class="text-xl font-semibold text-slate-900 dark:text-slate-100">Istoric mapări Plus-Auto</h2>
    @if ($mappingNotices->isEmpty())
        <p class="text-sm text-slate-600">Nu există mapări de verificat în istoric.</p>
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                    <tr>
                        <th scope="col" class="px-4 py-3">Sursă</th>
                        <th scope="col" class="px-4 py-3">Coduri din Plus-Auto</th>
                        <th scope="col" class="px-4 py-3">Încadrare temporară</th>
                        <th scope="col" class="px-4 py-3">Exemplu</th>
                        <th scope="col" class="px-4 py-3">Stare</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @foreach ($mappingNotices as $notice)
                        <tr>
                            <td class="px-4 py-3">
                                <a class="font-semibold underline" href="{{ route('admin.dealer-feeds.edit', $notice->source) }}">
                                    {{ $notice->source->dealer->company_name ?: $notice->source->dealer->name }}
                                </a>
                                <div class="text-xs text-slate-500">{{ $notice->source->name }}</div>
                            </td>
                            <td class="break-words px-4 py-3">
                                {{ \Illuminate\Support\Str::limit($notice->brand_code ?: 'Marcă nespecificată', 100) }}
                                /
                                {{ \Illuminate\Support\Str::limit($notice->model_code ?: 'Model nespecificat', 100) }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($notice->state === \App\Models\DealerFeedMappingNotice::FALLBACK)
                                    {{ $notice->local_brand }} · {{ $notice->local_model }}
                                @elseif ($notice->state === \App\Models\DealerFeedMappingNotice::MISSING_OTHER_MODEL)
                                    {{ $notice->local_brand }} · Opțiunea „Alt model” lipsește
                                @else
                                    Marcă fără corespondent
                                @endif
                            </td>
                            <td class="break-words px-4 py-3">
                                <span class="font-semibold">ID {{ $notice->external_id }}</span>
                                <div class="text-xs text-slate-500">{{ $notice->title }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($notice->resolved_at)
                                    <span class="font-semibold text-emerald-800">Rezolvată</span>
                                    <div class="text-xs text-slate-500">{{ $notice->resolved_at->format('d.m.Y H:i') }}</div>
                                @else
                                    <span class="font-semibold text-amber-800">De verificat</span>
                                    <div class="text-xs text-slate-500">Văzută ultima dată {{ $notice->last_seen_at->format('d.m.Y H:i') }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $mappingNotices->links() }}
    @endif
</section>
