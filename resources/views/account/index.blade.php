@extends('layouts.app')

@section('title', 'Contul meu')

@section('content')

@php
    $accountTab = request('tab', 'anunturi');
    $accountUnreadMessagesCount = \App\Models\Message::query()
        ->where('sender_id', '!=', auth()->id())
        ->whereNull('read_at')
        ->whereHas('conversation', fn ($query) => $query
            ->where(fn ($participantQuery) => $participantQuery
                ->where('buyer_id', auth()->id())
                ->whereNull('buyer_deleted_at'))
            ->orWhere(fn ($participantQuery) => $participantQuery
                ->where('seller_id', auth()->id())
                ->whereNull('seller_deleted_at')))
        ->count();
    $accountUser = auth()->user();
    $accountDealerUrl = $accountUser->user_type === 'dealer' ? $accountUser->dealer_public_url : null;
    $accountDealerLogoUrl = $accountUser->dealer_logo_url ?? null;
    $accountDealerInitial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($accountUser->company_name ?: $accountUser->name ?: 'P', 0, 1));
    $accountProfileInitial = $accountUser->user_type === 'dealer'
        ? $accountDealerInitial
        : \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($accountUser->name ?: 'U', 0, 1));
@endphp

<div id="accountFloatingMsg" class="fixed left-1/2 top-24 z-[90] hidden w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 rounded-2xl px-4 py-3 text-sm font-bold shadow-2xl ring-1 backdrop-blur transition-all sm:px-5"></div>

<div id="deactivateModal"
     class="fixed inset-0 z-[100] hidden items-center justify-center overflow-y-auto bg-slate-950/50 p-3 backdrop-blur-sm sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="deactivateModalTitle">
    <div class="w-full max-w-md rounded-3xl bg-white p-5 shadow-2xl dark:bg-[#1E1E1E] sm:p-7">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-black uppercase tracking-[0.18em] text-[#C81424]">Un ultim pas</p>
                <h2 id="deactivateModalTitle" class="mt-1 text-xl font-black text-gray-900 dark:text-white">Ai vândut mașina?</h2>
            </div>
            <button type="button"
                    id="deactivateModalClose"
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-2xl leading-none text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-[#2C2C2C] dark:hover:text-white"
                    aria-label="Dezactivează anunțul fără răspuns"
                    title="Dezactivează fără să răspunzi">
                &times;
            </button>
        </div>

        <p id="deactivateModalDescription" class="mt-3 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
            Răspunsul ne ajută să îmbunătățim iaAuto. Poți închide această fereastră și anunțul va fi dezactivat fără să completezi chestionarul.
        </p>

        <div id="deactivateStepAnswer" class="mt-6 grid grid-cols-2 gap-3">
            <button type="button" data-deactivate-answer="not_sold" class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-4 text-sm font-black text-gray-800 transition hover:border-gray-300 hover:bg-gray-100 dark:border-[#404040] dark:bg-[#252525] dark:text-gray-100 dark:hover:bg-[#2C2C2C]">
                Nu
            </button>
            <button type="button" data-deactivate-answer="sold" class="rounded-2xl bg-[#C81424] px-4 py-4 text-sm font-black text-white shadow-lg shadow-red-700/20 transition hover:bg-[#94111B]">
                Da
            </button>
        </div>

        <div id="deactivateStepChannel" class="mt-6 hidden">
            <p class="text-sm font-bold text-gray-700 dark:text-gray-200">Unde ai vândut-o?</p>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <button type="button" data-deactivate-channel="iaauto" class="rounded-2xl bg-[#C81424] px-4 py-4 text-sm font-black text-white shadow-lg shadow-red-700/20 transition hover:bg-[#94111B]">
                    Pe iaAuto
                </button>
                <button type="button" data-deactivate-channel="other_site" class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-4 text-sm font-black text-gray-800 transition hover:border-gray-300 hover:bg-gray-100 dark:border-[#404040] dark:bg-[#252525] dark:text-gray-100 dark:hover:bg-[#2C2C2C]">
                    Pe alt site
                </button>
            </div>
            <button type="button" id="deactivateBackButton" class="mt-4 text-sm font-bold text-gray-500 underline-offset-4 hover:text-gray-800 hover:underline dark:text-gray-400 dark:hover:text-white">
                Înapoi
            </button>
        </div>

        <div id="deactivateModalLoading" class="mt-6 hidden items-center justify-center gap-2 text-sm font-bold text-gray-500 dark:text-gray-400">
            <svg class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            Se dezactivează anunțul…
        </div>
    </div>
</div>

<div id="deleteServiceModal"
     class="fixed inset-0 z-[100] hidden items-center justify-center overflow-y-auto bg-slate-950/50 p-3 backdrop-blur-sm sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="deleteServiceModalTitle">
    <div class="w-full max-w-md rounded-3xl bg-white p-5 shadow-2xl dark:bg-[#1E1E1E] sm:p-7">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-black uppercase tracking-[0.18em] text-red-600 dark:text-red-300">Atenție</p>
                <h2 id="deleteServiceModalTitle" class="mt-1 text-xl font-black text-gray-900 dark:text-white">Ștergi definitiv anunțul?</h2>
            </div>
            <button type="button"
                    id="deleteServiceModalClose"
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-2xl leading-none text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-[#2C2C2C] dark:hover:text-white"
                    aria-label="Închide fereastra de ștergere">
                &times;
            </button>
        </div>

        <p class="mt-3 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
            Anunțul și imaginile lui vor fi șterse definitiv din cont. Linkul public va rămâne fără fotografiile încărcate. Această acțiune nu poate fi anulată.
        </p>

        <div id="deleteServiceModalActions" class="mt-6 grid grid-cols-2 gap-3">
            <button type="button"
                    id="deleteServiceCancel"
                    class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3.5 text-sm font-black text-gray-800 transition hover:border-gray-300 hover:bg-gray-100 dark:border-[#404040] dark:bg-[#252525] dark:text-gray-100 dark:hover:bg-[#2C2C2C]">
                Anulează
            </button>
            <button type="button"
                    id="deleteServiceConfirm"
                    onclick="submitDeleteService()"
                    class="rounded-2xl bg-[#C81424] px-4 py-3.5 text-sm font-black text-white shadow-lg shadow-red-700/20 transition hover:bg-[#94111B]">
                Șterge definitiv
            </button>
        </div>

        <div id="deleteServiceModalLoading" class="mt-6 hidden items-center justify-center gap-2 text-sm font-bold text-gray-500 dark:text-gray-400">
            <svg class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            Se șterge anunțul…
        </div>
    </div>
</div>

<div class="max-w-[1536px] mx-auto mt-10 mb-20 px-4 sm:px-6 lg:px-8">

    <div class="mb-10 flex flex-col items-start justify-between gap-4 lg:flex-row lg:items-center">
        <div class="min-w-0 break-words">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white tracking-tight">
                Salut, {{ auth()->user()->name }} 👋
            </h1>
            <p class="text-gray-500 dark:text-gray-400 mt-1">
                Gestionează anunțurile și setările contului tău.
            </p>
        </div>

        <div class="flex w-full flex-col items-start gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-stretch lg:shrink-0">
            <a href="{{ route('services.create') }}"
               class="px-5 py-3 bg-[#C81424] hover:bg-[#94111B] text-white font-bold rounded-xl shadow-lg
                      transition transform active:scale-95 flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Publică Anunț Nou
            </a>

            <a href="{{ route('page.contract-auto') }}"
               class="inline-flex min-h-12 w-full items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-bold leading-tight text-gray-900 shadow-sm transition hover:border-[#C81424]/40 hover:bg-[#fff8f8] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C81424] focus-visible:ring-offset-2 dark:border-[#383838] dark:bg-[#1e1e1e] dark:text-gray-100 dark:hover:border-[#C81424]/60 dark:hover:bg-[#2a1618] dark:focus-visible:ring-offset-[#121212] sm:w-auto sm:px-4">
                <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-[#C81424] dark:text-[#ff8b94]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" />
                    <path d="M14 2v6h6M8 13h8m-8 4h8" />
                </svg>
                <span>Generează contract de vânzare-cumpărare</span>
                <svg aria-hidden="true" class="ml-auto h-4 w-4 shrink-0 text-[#C81424] dark:text-[#ff8b94]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 18 6-6-6-6" />
                </svg>
            </a>
        </div>
    </div>

    <div class="mb-8 border-b border-gray-200 pb-3 dark:border-[#333333] sm:pb-4">
        @php
            $accountNavItemClasses = 'group relative flex min-h-[72px] w-full flex-col items-center justify-center gap-1.5 rounded-xl border px-1.5 py-2 text-center text-[11px] font-semibold leading-tight transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C81424] focus-visible:ring-offset-2 sm:min-h-[78px] sm:px-2 sm:py-3 sm:text-xs lg:text-sm';
            $accountNavActiveClasses = 'border-[#C81424] bg-[#fff3f4] text-[#C81424] shadow-sm ring-1 ring-[#C81424]/10 dark:bg-[#32171a] dark:text-[#ff8b94]';
            $accountNavInactiveClasses = 'border-slate-200 bg-white/75 text-slate-600 shadow-sm hover:-translate-y-0.5 hover:border-[#C81424]/40 hover:bg-[#fff8f8] hover:text-[#C81424] active:scale-[0.98] dark:border-[#383838] dark:bg-[#1e1e1e] dark:text-gray-300 dark:hover:border-[#C81424]/60 dark:hover:bg-[#2a1618] dark:hover:text-white';
        @endphp
        <ul @class([
            'grid grid-cols-3 gap-2 sm:flex sm:flex-wrap sm:items-stretch sm:gap-3 lg:gap-4',
        ])>
            <li class="sm:flex-1">
                <a href="?tab=anunturi"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'anunturi' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M7 3.75h7l3 3v13.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" />
                        <path d="M14 3.75v3h3M8.5 11h7M8.5 14.5h7M8.5 18h4" />
                    </svg>
                    <span>Anunțuri Active</span>
                </a>
            </li>
            <li class="sm:flex-1">
                <a href="?tab=dezactivate"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'dezactivate' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="M10 9v6M14 9v6" />
                    </svg>
                    <span>Anunțuri Inactive</span>
                </a>
            </li>
            <li class="sm:flex-1">
                <a href="?tab=mesaje"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'mesaje' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3.5" y="5.5" width="17" height="13" rx="2" />
                        <path d="m4.5 7 7.5 6 7.5-6" />
                    </svg>
                    <span>Mesaje</span>
                   <span data-unread-badge class="{{ $accountUnreadMessagesCount > 0 ? 'inline-flex' : 'hidden' }} absolute right-2 top-2 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-black leading-4 text-white sm:min-w-5 sm:text-[11px] {{ $accountTab === 'mesaje' ? 'bg-[#C81424]/90' : 'bg-[#C81424]' }}">
                       {{ $accountUnreadMessagesCount > 99 ? '99+' : ($accountUnreadMessagesCount ?: '') }}
                   </span>
                </a>
            </li>
            <li class="sm:flex-1">
                <a href="?tab=favorite"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'favorite' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20.5 8.8c0 5.2-8.5 10-8.5 10s-8.5-4.8-8.5-10a4.6 4.6 0 0 1 8.5-2.4 4.6 4.6 0 0 1 8.5 2.4Z" />
                    </svg>
                    <span>Anunțuri Favorite</span>
                </a>
            </li>
            <li class="sm:flex-1">
                <a href="?tab=cautari"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'cautari' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="10.8" cy="10.8" r="6.8" />
                        <path d="m16 16 4.5 4.5" />
                    </svg>
                    <span>Căutări favorite</span>
                </a>
            </li>
            <li class="sm:flex-1">
                <a href="?tab=profil"
                   class="{{ $accountNavItemClasses }} {{ $accountTab === 'profil' ? $accountNavActiveClasses : $accountNavInactiveClasses }}">
                    <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 3 1.2 1.9 2.2.5.5 2.2 1.9 1.2-1.9 1.2-.5 2.2-2.2.5L12 15l-1.2-1.9-2.2-.5-.5-2.2-1.9-1.2 1.9-1.2.5-2.2 2.2-.5L12 3Z" />
                        <circle cx="12" cy="9.5" r="2.2" />
                        <path d="M7.5 20.5a4.5 4.5 0 0 1 9 0" />
                    </svg>
                    <span>Setări</span>
                </a>
            </li>
            @if($accountDealerUrl)
                <li class="sm:flex-1">
                    <a href="{{ $accountDealerUrl }}" target="_blank" rel="noopener"
                       class="{{ $accountNavItemClasses }} {{ $accountNavInactiveClasses }}">
                        <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 20h16M6.5 20V8.5L12 5l5.5 3.5V20M9 20v-5h6v5M9 10h.01M12 10h.01M15 10h.01" />
                        </svg>
                        <span class="sm:hidden">Parc</span>
                        <span class="hidden sm:inline">Pagina parcului</span>
                    </a>
                </li>
            @endif
        </ul>
    </div>

    {{-- TAB 1: ANUNȚURILE MELE --}}
    @if(in_array($accountTab, ['anunturi', 'dezactivate'], true))

        @php
            $isDeactivatedTab = $accountTab === 'dezactivate';
            $myServicesQuery = \App\Models\Service::withTrashed()
                ->where('user_id', auth()->id());

            if ($isDeactivatedTab) {
                $myServicesQuery
                    ->onlyTrashed()
                    ->where('status', \App\Models\Service::STATUS_DEACTIVATED)
                    ->whereNotNull('images')
                    ->orderBy('deleted_at', 'desc');
            } else {
                $myServicesQuery
                    ->whereNull('deleted_at')
                    ->orderBy('created_at', 'desc');
            }

            $myServices = $myServicesQuery->get();
        @endphp

        @if($myServices->isEmpty())
            <div class="text-center py-16 bg-gray-50 dark:bg-[#1E1E1E] rounded-2xl border border-dashed border-gray-300 dark:border-[#333333]">
                <p class="text-gray-600 dark:text-gray-400 text-lg">
                    {{ $isDeactivatedTab ? 'Nu ai anunțuri inactive.' : 'Nu ai publicat niciun anunț încă.' }}
                </p>
            </div>
        @else

        <div id="myServicesList" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            @foreach($myServices as $service)
            <div class="bg-white dark:bg-[#1E1E1E] rounded-2xl shadow-sm border border-gray-200 dark:border-[#333333]
                        overflow-hidden hover:shadow-lg transition-all duration-300 group"
                 id="service-{{ $service->id }}">

                {{-- 🔥 MODIFICAT AICI: Link SEO Friendly --}}
                <a href="{{ $service->public_url }}" class="block relative overflow-hidden">
                    <img src="{{ $service->main_image_url }}"
                         class="w-full h-48 object-cover transition-transform duration-500 group-hover:scale-105"
                         alt="{{ $service->title }}">

                    <span class="absolute top-2 right-2 px-2 py-1 text-xs font-bold rounded-md shadow-sm
                        {{ $service->status === 'active' ? 'bg-green-100 text-green-700 dark:bg-green-900/20 dark:text-green-300' : 'bg-gray-100 text-gray-600 dark:bg-[#333333] dark:text-gray-300' }}">
                        {{ $isDeactivatedTab ? 'Dezactivat' : ucfirst($service->status ?? 'Activ') }}
                    </span>
                </a>

                <div class="p-5">
                    <h3 class="font-bold text-lg text-gray-900 dark:text-white truncate mb-1">
                        {{ $service->title }}
                    </h3>

                    <p class="text-gray-700 dark:text-gray-300 font-semibold text-sm mb-3">
                        @if($service->price_value)
                            {{ number_format($service->price_value, 0, ',', '.') }} {{ $service->currency }}
                            @if($service->price_type == 'negotiable')
                                <span class="text-gray-400 font-normal text-xs ml-1">(Negociabil)</span>
                            @endif
                        @else
                            <span class="text-orange-500">Cere ofertă</span>
                        @endif
                    </p>

                    <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400 border-t border-gray-100 dark:border-[#333333] pt-3 mb-4">
                        <span class="flex items-center gap-1">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                            {{ $service->views }}
                        </span>
                        <span>{{ $service->created_at->format('d.m.Y') }}</span>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        @if($isDeactivatedTab)
                            <button type="button"
                                    data-id="{{ $service->id }}"
                                    data-url="{{ route('services.activate', $service->id) }}"
                                    onclick="activateService(this)"
                                    title="Activează anunțul"
                                    class="min-h-10 px-1.5 py-2 text-xs font-semibold leading-tight bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 rounded-lg hover:bg-green-100 dark:hover:bg-green-900/40 transition flex items-center justify-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7 7 7-7 7" />
                                </svg>
                                <span>Activează</span>
                            </button>
                        @else
                            <button type="button"
                                    data-id="{{ $service->id }}"
                                    data-url="{{ route('services.renew', $service->id) }}"
                                    onclick="refreshService(this)"
                                    title="Reactualizează anunțul"
                                    class="min-h-10 px-1.5 py-2 text-xs font-semibold leading-tight bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 rounded-lg hover:bg-green-100 dark:hover:bg-green-900/40 transition flex items-center justify-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" class="hidden h-4 w-4 shrink-0 sm:block" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span>Reactualizează</span>
                            </button>
                        @endif
                        <a href="{{ route('services.edit', $service->id) }}"
                           class="px-2 py-2 text-xs font-semibold text-center bg-[#fff4f5] dark:bg-[#2a1013] text-[#C81424] dark:text-red-300 rounded-lg hover:bg-[#ffe7ea] dark:hover:bg-[#3a171c] transition flex items-center justify-center gap-1">
                            Editare
                        </a>

                        @if(!$isDeactivatedTab && $service->status === 'active')
                            <button type="button"
                                    data-id="{{ $service->id }}"
                                    data-url="{{ route('services.deactivate', $service->id) }}"
                                    onclick="openDeactivateModal(this)"
                                    class="px-2 py-2 text-xs font-semibold text-center bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-300 rounded-lg hover:bg-amber-100 dark:hover:bg-amber-900/40 transition flex items-center justify-center gap-1">
                                Dezactivează
                            </button>
                        @endif

                        @if($isDeactivatedTab)
                            <button type="button"
                                    data-id="{{ $service->id }}"
                                    data-url="{{ route('services.destroy', $service->id) }}"
                                    onclick="openDeleteServiceModal(this)"
                                    class="px-2 py-2 text-xs font-semibold text-center bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 rounded-lg hover:bg-red-100 dark:hover:bg-red-400 transition flex items-center justify-center gap-1">
                                Șterge
                            </button>
                        @endif
                    </div>

                    <div class="mt-2 grid grid-cols-3 gap-2">
                        <button type="button"
        data-url="{{ $service->public_url }}"
        data-title="{{ e($service->title) }}"
        onclick="setShareUrl(this); shareFacebook()"
        class="w-full px-2 py-2 text-xs font-medium bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-300 rounded-lg hover:bg-blue-100 dark:hover:bg-blue-900/35 transition flex items-center justify-center gap-2">
                            <svg class="w-4 h-4 text-blue-600 dark:text-blue-300" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M22 12a10 10 0 10-11.5 9.9v-7H8v-3h2.5V9.8c0-2.5 1.5-3.9 3.8-3.9 1.1 0 2.2.2 2.2.2v2.4h-1.2c-1.2 0-1.6.8-1.6 1.6V12H16.9l-.4 3h-2.2v7A10 10 0 0022 12z"/>
                            </svg>
                            <span class="hidden sm:inline">Facebook</span>
                        </button>

                        <button type="button"
                                data-url="{{ $service->public_url }}"
                                data-title="{{ e($service->title) }}"
                                onclick="setShareUrl(this); shareWhatsapp()"
                                class="w-full px-2 py-2 text-xs font-medium bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 rounded-lg hover:bg-green-100 dark:hover:bg-green-900/35 transition flex items-center justify-center gap-2">
                            <svg class="w-4 h-4 text-green-600 dark:text-green-300" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M20.5 3.5A11 11 0 003.9 18.6L3 22l3.5-.9A11 11 0 1020.5 3.5zm-9.5 18a8.9 8.9 0 01-4.5-1.2l-.3-.2-2.1.5.6-2-.2-.3A9 9 0 1111 21.5zm5.2-6.6c-.3-.2-1.7-.8-2-.9s-.5-.2-.7.2-.8.9-1 1.1-.4.2-.7 0a7.4 7.4 0 01-2.2-1.4 8.2 8.2 0 01-1.5-1.9c-.2-.3 0-.5.1-.6l.5-.6c.2-.2.2-.4.3-.6s0-.4 0-.6-.7-1.7-1-2.3c-.3-.7-.6-.6-.7-.6h-.6c-.2 0-.6.1-.9.4s-1.2 1.1-1.2 2.8 1.2 3.2 1.4 3.4a13 13 0 005 4.6c.7.3 1.2.5 1.6.6.7.2 1.3.2 1.8.1.6-.1 1.7-.7 1.9-1.4s.2-1.2.1-1.4-.3-.2-.6-.4z"/>
                            </svg>
                            <span class="hidden sm:inline">WhatsApp</span>
                        </button>

                        <button type="button"
                                data-url="{{ $service->public_url }}"
                                onclick="setShareUrl(this); copyLink(this)"
                                class="w-full px-2 py-2 text-xs font-medium bg-gray-50 dark:bg-[#252525] text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-[#2f2f2f] transition flex items-center justify-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-2 10h2a2 2 0 002-2V10a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <span class="hidden sm:inline">Copiază</span>
                        </button>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    @endif


    {{-- TAB 2: FAVORITE --}}
    @if($accountTab === 'favorite')

        @php
            $favorites = auth()->user()
                ->favorites()
                ->with('service')
                ->get()
                ->pluck('service')
                ->filter();
        @endphp

        @if($favorites->isEmpty())
            <div id="favoriteEmptyMsg" class="text-center py-16 bg-gray-50 dark:bg-[#1E1E1E] rounded-2xl border border-dashed border-gray-300 dark:border-[#333333]">
                <p class="text-gray-500 dark:text-gray-400 text-lg">Nu ai niciun anunț salvat la favorite.</p>
            </div>
        @else

        <div id="favoriteEmptyMsg" class="hidden text-center py-16 bg-gray-50 dark:bg-[#1E1E1E] rounded-2xl border border-dashed border-gray-300 dark:border-[#333333]">
            <p class="text-gray-500 dark:text-gray-400 text-lg">Nu ai niciun anunț salvat la favorite.</p>
        </div>

        <div id="favoriteList" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            @foreach($favorites as $service)
            <div class="bg-white dark:bg-[#1E1E1E] rounded-2xl shadow-sm border border-gray-200 dark:border-[#333333] p-4 favorite-card transition-colors group"
                 id="favorite-{{ $service->id }}">

                {{-- 🔥 MODIFICAT AICI: Link SEO Friendly --}}
                <a href="{{ $service->public_url }}">
                    <img src="{{ $service->main_image_url }}"
                         class="w-full h-40 object-cover rounded-xl mb-3 bg-gray-100 dark:bg-[#2C2C2C] group-hover:scale-[1.02] transition-transform duration-300">
                </a>

                <h3 class="font-bold text-lg text-gray-900 dark:text-white truncate">{{ $service->title }}</h3>

                <p class="text-gray-700 dark:text-gray-300 font-semibold text-sm mt-1">
                    @if($service->price_value)
                        {{ number_format($service->price_value, 0, ',', '.') }} {{ $service->currency }}
                    @else
                        Cere ofertă
                    @endif
                </p>

                <button onclick="toggleFavorite({{ $service->id }}, this)"
                        class="mt-4 w-full px-3 py-2.5 text-sm font-medium bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 rounded-lg hover:bg-red-200 dark:hover:bg-red-900/50 transition flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                    Scoate din favorite
                </button>
            </div>
            @endforeach
        </div>
        @endif
    @endif

    {{-- TAB 3: CAUTARI FAVORITE --}}
    @if($accountTab === 'cautari')
        @php
            $savedSearches = auth()->user()
                ->savedSearches()
                ->latest('updated_at')
                ->get();
        @endphp

        @if($savedSearches->isEmpty())
            <div class="text-center py-16 bg-gray-50 dark:bg-[#1E1E1E] rounded-2xl border border-dashed border-gray-300 dark:border-[#333333]">
                <p class="text-gray-500 dark:text-gray-400 text-lg">Nu ai nicio căutare favorită salvată.</p>
                <a href="{{ route('cars.index') }}" class="mt-5 inline-flex items-center justify-center rounded-xl bg-[#C81424] px-5 py-3 text-sm font-black text-white transition hover:bg-[#94111B]">
                    Caută mașini
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
                @foreach($savedSearches as $savedSearch)
                    @php
                        $filters = collect($savedSearch->filters ?: [])
                            ->only(['brand', 'model', 'locality', 'county', 'price_min', 'price_max', 'year_min', 'year_max', 'km_min', 'km_max'])
                            ->filter(fn ($value) => $value !== null && $value !== '')
                            ->all();

                        $filterSummary = collect($filters)
                            ->map(function ($value, $key) {
                                $labels = [
                                    'brand' => 'Marca',
                                    'model' => 'Model',
                                    'locality' => 'Localitate',
                                    'county' => 'Județ',
                                    'price_min' => 'Preț min',
                                    'price_max' => 'Preț max',
                                    'year_min' => 'An min',
                                    'year_max' => 'An max',
                                    'km_min' => 'Km min',
                                    'km_max' => 'Km max',
                                ];

                                return ($labels[$key] ?? $key) . ': ' . $value;
                            })
                            ->implode(' - ');
                    @endphp

                    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-[#C81424]/30 hover:shadow-md dark:border-[#333333] dark:bg-[#1E1E1E]">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h3 class="truncate text-lg font-black text-gray-900 dark:text-white">{{ $savedSearch->name }}</h3>
                                <p class="mt-1 text-xs font-semibold text-gray-500 dark:text-gray-400">
                                    Salvată {{ $savedSearch->updated_at->diffForHumans() }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('saved-searches.destroy', $savedSearch) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-red-100 px-3 py-2 text-xs font-bold text-red-600 transition hover:bg-red-50 dark:border-red-900/40 dark:text-red-300 dark:hover:bg-red-950/30">
                                    Șterge
                                </button>
                            </form>
                        </div>

                        <p class="mt-4 min-h-10 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                            {{ $filterSummary ?: 'Căutare generală de anunțuri auto' }}
                        </p>

                        <a href="{{ $savedSearch->url }}" class="mt-5 inline-flex w-full items-center justify-center rounded-xl bg-[#C81424] px-4 py-3 text-sm font-black text-white transition hover:bg-[#94111B]">
                            Deschide căutarea
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    {{-- TAB 4: MESAJE --}}
    @if($accountTab === 'mesaje')

        @php
            $activeConversation = null;
            $activeConversationMessages = collect();
            $activeConversationId = (int) request('conversation', 0);

            if ($activeConversationId > 0) {
                $activeConversation = \App\Models\Conversation::query()
                    ->with(['buyer', 'seller', 'service'])
                    ->where(fn ($query) => $query
                        ->where(fn ($participantQuery) => $participantQuery
                            ->where('buyer_id', auth()->id())
                            ->whereNull('buyer_deleted_at'))
                        ->orWhere(fn ($participantQuery) => $participantQuery
                            ->where('seller_id', auth()->id())
                            ->whereNull('seller_deleted_at')))
                    ->find($activeConversationId);

                if ($activeConversation) {
                    \App\Models\Message::query()
                        ->where('conversation_id', $activeConversation->id)
                        ->where('sender_id', '!=', auth()->id())
                        ->whereNull('read_at')
                        ->update(['read_at' => now()]);

                    $activeConversationMessages = $activeConversation->messages()
                        ->with('sender')
                        ->latest('id')
                        ->limit(50)
                        ->get();

                    $activeConversationMessages = $activeConversationMessages
                        ->sortBy('id')
                        ->values();
                }
            }

            $conversations = \App\Models\Conversation::query()
                ->with(['buyer', 'seller', 'service', 'latestMessage.sender'])
                ->withCount([
                    'messages as unread_count' => fn ($query) => $query
                        ->where('sender_id', '!=', auth()->id())
                        ->whereNull('read_at'),
                ])
                ->where(fn ($query) => $query
                    ->where(fn ($participantQuery) => $participantQuery
                        ->where('buyer_id', auth()->id())
                        ->whereNull('buyer_deleted_at'))
                    ->orWhere(fn ($participantQuery) => $participantQuery
                        ->where('seller_id', auth()->id())
                        ->whereNull('seller_deleted_at')))
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('COALESCE(last_message_at, updated_at)'))
                ->paginate(12)
                ->withQueryString();
        @endphp

        @if(session('success'))
            <div class="mb-5 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-bold text-green-800 dark:border-green-900/50 dark:bg-green-950/40 dark:text-green-200">
                {{ session('success') }}
            </div>
        @endif

        @if($activeConversation)
            @php
                $other = $activeConversation->otherParticipant(auth()->user());
                $service = $activeConversation->service;
            @endphp

            <div class="mb-5 rounded-2xl border border-gray-200 bg-white p-3 shadow-sm dark:border-[#333] dark:bg-[#1E1E1E] sm:p-4">
                <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 text-base font-black text-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            {{ strtoupper(substr($other?->name ?? 'U', 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <h2 class="truncate text-base font-black text-gray-900 dark:text-white">{{ $other?->name ?? 'Utilizator' }}</h2>
                            <p class="truncate text-xs font-semibold text-gray-500 dark:text-gray-400">
                                {{ $activeConversation->buyer_id === auth()->id() ? 'Discuție cu vânzătorul' : 'Întrebare de la cumpărător' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2 lg:justify-end">
                        <a href="{{ route('account.index', ['tab' => 'mesaje']) }}"
                           class="inline-flex items-center justify-center rounded-lg border border-gray-200 px-3 py-2 text-xs font-black text-gray-700 transition hover:border-[#C81424] hover:text-[#C81424] dark:border-[#333] dark:text-gray-200">
                            Inbox
                        </a>
                        @if($service)
                            <a href="{{ $service->public_url }}"
                               class="inline-flex items-center justify-center rounded-lg bg-slate-800 px-3 py-2 text-xs font-black text-white transition hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600">
                                Vezi anunțul
                            </a>
                        @endif
                        <form method="POST"
                              action="{{ route('messages.destroyConversation', $activeConversation) }}"
                              onsubmit="return confirm('Ștergi această conversație?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="inline-flex items-center justify-center rounded-lg bg-red-50 px-3 py-2 text-xs font-black text-red-600 transition hover:bg-red-100 dark:bg-red-900/20 dark:text-red-300 dark:hover:bg-red-900/35">
                                Șterge
                            </button>
                        </form>
                    </div>
                </div>

                @if($service)
                    <a href="{{ $service->public_url }}"
                       class="mt-3 flex gap-3 rounded-xl border border-gray-100 bg-gray-50 p-2 transition hover:border-[#C81424]/40 hover:bg-white dark:border-[#333] dark:bg-[#181818] dark:hover:bg-[#252525]">
                        <img src="{{ $service->main_image_url }}"
                             alt="{{ $service->title }}"
                             class="h-16 w-20 shrink-0 rounded-lg object-cover bg-gray-100 dark:bg-[#252525]">
                        <div class="min-w-0 flex-1">
                            <p class="text-[11px] font-black uppercase tracking-wide text-slate-500 dark:text-slate-400">Anunț asociat</p>
                            <h3 class="mt-0.5 line-clamp-1 text-sm font-black text-gray-900 dark:text-white">{{ $service->title }}</h3>
                            <p class="mt-0.5 text-xs font-bold text-gray-600 dark:text-gray-300">
                                @if($service->price_value)
                                    {{ number_format($service->price_value, 0, ',', '.') }} {{ $service->currency }}
                                @else
                                    Cere ofertă
                                @endif
                            </p>
                        </div>
                    </a>
                @endif
            </div>

            <div class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-[#333] dark:bg-[#181818] sm:p-4">
                <div id="conversationMessages" class="h-[420px] space-y-4 overflow-y-auto pr-1 sm:h-[500px] sm:pr-2" data-last-message-id="{{ $activeConversationMessages->last()?->id ?? 0 }}">
                    @foreach($activeConversationMessages as $message)
                        @include('messages.partials.message', ['message' => $message, 'currentUserId' => auth()->id()])
                    @endforeach
                </div>
            </div>

            <form method="POST" action="{{ route('messages.store', $activeConversation) }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-[#333] dark:bg-[#1E1E1E]">
                @csrf
                <label for="messageBody" class="mb-2 block text-xs font-black uppercase tracking-wide text-gray-500 dark:text-gray-400">Răspuns</label>
                <textarea id="messageBody"
                          name="body"
                          rows="4"
                          maxlength="2000"
                          required
                          aria-describedby="message-body-guidance"
                          class="w-full resize-none rounded-xl border border-gray-300 bg-gray-50 px-4 py-3 text-sm text-gray-900 outline-none transition focus:border-[#C81424] focus:ring-2 focus:ring-[#C81424]/20 dark:border-[#404040] dark:bg-[#252525] dark:text-white"
                          placeholder="Scrie mesajul tău...">{{ old('body') }}</textarea>
                <p id="message-body-guidance" class="mt-2 text-xs text-gray-500 dark:text-gray-400">Numerele de telefon și adresele de e-mail nu sunt permise în mesaje.</p>
                @error('body')
                    <p class="mt-2 text-sm font-semibold text-red-600">{{ $message }}</p>
                @enderror
                <div class="mt-3 flex justify-end">
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-slate-800 px-6 py-3 text-sm font-black text-white shadow-lg shadow-slate-900/10 transition hover:bg-slate-900 active:scale-95 dark:bg-slate-700 dark:hover:bg-slate-600">
                        Trimite mesaj
                    </button>
                </div>
            </form>

            <script>
                window.activeConversationPollUrl = @json(route('messages.poll', $activeConversation));
                window.activeConversationDeleteBaseUrl = @json(url('/mesaje/mesaj'));
                window.activeConversationCsrfToken = @json(csrf_token());
            </script>
        @elseif($conversations->isEmpty())
            <div class="text-center py-16 bg-gray-50 dark:bg-[#1E1E1E] rounded-2xl border border-dashed border-gray-300 dark:border-[#333333]">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Nu ai mesaje încă.</h2>
                <p class="mt-2 text-gray-500 dark:text-gray-400">Când contactezi un vânzător sau primești întrebări la un anunț, conversațiile apar aici.</p>
            </div>
        @else
            <div class="grid gap-4">
                @foreach($conversations as $conversation)
                    @php
                        $other = $conversation->otherParticipant(auth()->user());
                        $latest = $conversation->latestMessage;
                        $service = $conversation->service;
                    @endphp

                    <article class="rounded-2xl border border-gray-200 bg-white p-3 shadow-sm transition hover:-translate-y-0.5 hover:border-[#C81424]/25 hover:shadow-lg dark:border-[#333333] dark:bg-[#1E1E1E]">
                        <div class="flex items-center gap-3">
                            <a href="{{ route('account.index', ['tab' => 'mesaje', 'conversation' => $conversation->id]) }}"
                               class="flex min-w-0 flex-1 items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#fff4f5] text-sm font-black text-[#C81424] dark:bg-[#2a1013] dark:text-red-200">
                                    {{ strtoupper(substr($other?->name ?? 'U', 0, 1)) }}
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <p class="truncate text-sm font-black leading-5 text-gray-900 dark:text-white">{{ $other?->name ?? 'Utilizator' }}</p>
                                        @if($conversation->unread_count)
                                            <span class="inline-flex min-w-5 shrink-0 items-center justify-center rounded-full bg-[#C81424] px-1.5 text-[10px] font-black leading-5 text-white">{{ $conversation->unread_count }}</span>
                                        @endif
                                    </div>
                                    <p class="truncate text-xs font-semibold leading-4 text-gray-500 dark:text-gray-400">
                                        {{ $conversation->buyer_id === auth()->id() ? 'Discuție cu vânzătorul' : 'Întrebare de la cumpărător' }}
                                    </p>
                                </div>
                            </a>

                            <div class="flex shrink-0 items-center gap-2">
                                <p class="hidden text-[11px] font-semibold text-gray-400 sm:block">
                                    {{ optional($conversation->last_message_at ?? $conversation->updated_at)->diffForHumans() }}
                                </p>
                                <form method="POST"
                                      action="{{ route('messages.destroyConversation', $conversation) }}"
                                      onsubmit="return confirm('Ștergi această conversație?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center justify-center rounded-lg bg-red-50 px-3 py-2 text-xs font-black leading-none text-red-600 transition hover:bg-red-100 dark:bg-red-900/20 dark:text-red-300 dark:hover:bg-red-900/35">
                                        Șterge
                                    </button>
                                </form>
                            </div>
                        </div>

                        <a href="{{ route('account.index', ['tab' => 'mesaje', 'conversation' => $conversation->id]) }}"
                           class="mt-2 block rounded-xl border border-gray-100 bg-gray-50 p-2 transition hover:border-[#C81424]/30 hover:bg-white dark:border-[#333333] dark:bg-[#181818] dark:hover:bg-[#252525]">
                            <p class="mb-2 line-clamp-1 text-sm text-gray-600 dark:text-gray-300">
                                @if($latest)
                                    <span class="font-black text-gray-900 dark:text-white">{{ $latest->sender_id === auth()->id() ? 'Tu:' : ($latest->sender?->name . ':') }}</span>
                                    {{ $latest->body }}
                                @else
                                    Conversație nouă
                                @endif
                            </p>

                            @if($service)
                                <div class="flex items-center gap-3">
                                    <img src="{{ $service->main_image_url }}"
                                         alt="{{ $service->title }}"
                                         class="h-14 w-16 shrink-0 rounded-lg object-cover bg-gray-100 dark:bg-[#252525] sm:w-20">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <p class="truncate text-[11px] font-black uppercase tracking-wide text-[#C81424]">Anunț asociat</p>
                                            <span class="hidden h-1 w-1 rounded-full bg-gray-300 sm:block"></span>
                                            <p class="hidden truncate text-[11px] font-semibold text-gray-400 sm:block">
                                                {{ optional($conversation->last_message_at ?? $conversation->updated_at)->diffForHumans() }}
                                            </p>
                                        </div>
                                        <p class="mt-0.5 line-clamp-1 text-sm font-black leading-5 text-gray-900 dark:text-white">{{ $service->title }}</p>
                                        <p class="text-xs font-bold leading-4 text-gray-600 dark:text-gray-300">
                                            @if($service->price_value)
                                                {{ number_format($service->price_value, 0, ',', '.') }} {{ $service->currency }}
                                            @else
                                                Cere ofertă
                                            @endif
                                        </p>
                                    </div>
                                    <div class="hidden shrink-0 items-center text-xs font-black text-[#C81424] md:flex">
                                        Deschide
                                    </div>
                                </div>
                            @else
                                <div class="flex min-h-14 items-center rounded-lg px-3 text-sm font-semibold text-gray-500 dark:text-gray-400">
                                    Anunț indisponibil
                                </div>
                            @endif
                        </a>
                    </article>
                @endforeach
            </div>

            <div class="mt-6">
                {{ $conversations->links() }}
            </div>
        @endif
    @endif


   {{-- TAB 5: PROFIL --}}
   @if($accountTab === 'profil')

   <div class="w-full">

       <div class="bg-white dark:bg-[#1E1E1E] border border-gray-200 dark:border-[#333333] shadow-xl rounded-2xl overflow-hidden flex flex-col md:flex-row transition-colors">

           <div class="w-full md:w-1/4 bg-gray-50 dark:bg-[#181818] p-6 border-b md:border-b-0 md:border-r border-gray-200 dark:border-[#333333] flex flex-col items-center text-center justify-center">

                <div class="relative">
                    <div id="profileLogoAvatar"
                        data-initial="{{ $accountProfileInitial }}"
                         class="{{ $accountDealerLogoUrl ? 'rounded-2xl border border-gray-200 bg-white text-[#C81424] dark:border-[#333333] dark:bg-[#252525]' : 'rounded-full bg-gradient-to-br from-[#C81424] to-[#5f0f14] text-white' }} mb-3 flex h-20 w-20 items-center justify-center overflow-hidden text-2xl font-bold shadow-lg select-none">
                        @if($accountDealerLogoUrl)
                            <img src="{{ $accountDealerLogoUrl }}" alt="Logo {{ auth()->user()->company_name ?: 'parc auto' }}" class="h-full w-full object-cover object-center">
                        @else
                            <span>{{ $accountProfileInitial }}</span>
                        @endif
                    </div>
                    <div class="absolute bottom-3 right-0 w-4 h-4 bg-green-500 border-2 border-white dark:border-[#181818] rounded-full"></div>
                </div>

                <h2 class="text-lg font-bold text-gray-900 dark:text-white truncate w-full px-2">
                    {{ auth()->user()->name }}
                </h2>

                <div class="mt-1 px-3 py-1 bg-white dark:bg-[#252525] border border-gray-200 dark:border-[#333333] rounded-full text-xs text-gray-500 dark:text-gray-400 shadow-sm">
                    Membru din {{ auth()->user()->created_at->format('Y') }}
                </div>
           </div>

           <div class="w-full md:w-3/4 p-8">

                <div class="flex items-center justify-between mb-8">
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Setări Cont</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">Actualizează datele tale de identificare.</p>
                    </div>
                </div>

                <div id="profileSavedMsg" class="hidden mb-6 p-3 rounded-lg text-sm font-medium text-center transition-all"></div>

                <div class="space-y-6">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                        <div>
                            <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Numele tău</label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 group-focus-within:text-[#C81424] transition-colors">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                    </svg>
                                </div>
                                <input id="editName" type="text" value="{{ auth()->user()->name }}"
                                    class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                                           bg-gray-50 dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm">
                            </div>

                        </div>

                        <div>
                            <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Email</label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 group-focus-within:text-[#C81424] transition-colors">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <input id="editEmail" type="email" value="{{ auth()->user()->email }}"
                                    class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                                           bg-gray-50 dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm">
                            </div>
                        </div>
                    </div>
{{-- TIP CONT + DATE PARC AUTO --}}
<div class="bg-gray-50 dark:bg-[#252525] rounded-2xl border border-gray-200 dark:border-[#333333] p-5">
    <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
        <span class="text-base">🏷️</span> Tip cont
    </h3>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Selectează tipul
            </label>

            @php $ut = auth()->user()->user_type ?? 'individual'; @endphp

            <select id="editUserType"
                class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                       bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                       focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm">
                <option value="individual" {{ $ut === 'individual' ? 'selected' : '' }}>Persoană fizică</option>
                <option value="dealer" {{ $ut === 'dealer' ? 'selected' : '' }}>Parc auto</option>
            </select>

            <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                Dacă alegi „Parc auto”, îți apar câmpuri suplimentare.
            </p>
        </div>
    </div>

    <div id="dealerFieldsProfile" class="mt-5 space-y-4 hidden">
	<p class="text-xs text-gray-500 dark:text-gray-400 mb-2">
        🔒 Datele firmei sunt afișate public pe anunțuri și cresc încrederea cumpărătorilor.
    </p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                    Nume parc auto / firmă
                </label>
                <input id="editCompanyName" type="text" value="{{ auth()->user()->company_name }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Ex: AutoBest SRL">
            </div>
			<div class="mt-2 min-h-[20px] text-sm font-medium" id="companyCheckMsg"></div>
<div class="mt-1 text-sm" id="companySuggestions"></div>


            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">CUI</label>
                <input id="editCui" type="text" value="{{ auth()->user()->cui }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="RO12345678">
            </div>

            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Telefon parc auto</label>
                <input id="editDealerPhone" type="text" value="{{ auth()->user()->phone }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="07xx xxx xxx">
            </div>

            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Telefon 2</label>
                <input id="editDealerPhone2" type="text" value="{{ auth()->user()->phone_2 }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Opțional">
            </div>

            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Telefon 3</label>
                <input id="editDealerPhone3" type="text" value="{{ auth()->user()->phone_3 }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Opțional">
            </div>

            @php
                $dealerWorkLocationsAvailable = \App\Models\DealerWorkLocation::tableExists();
                if ($dealerWorkLocationsAvailable) {
                    $dealerCounties = \App\Models\County::query()->orderBy('name')->get(['id', 'name', 'slug']);
                    $dealerLocationLabelClass = 'block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider';
                    $dealerLocationControlClass = 'w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-900 outline-none transition focus:border-[#C81424] focus:ring-2 focus:ring-[#C81424]/20 disabled:opacity-60 dark:border-[#404040] dark:bg-[#2C2C2C] dark:text-white';
                    $primaryLocality = $accountUser->user_type === 'dealer' ? $accountUser->primaryDealerLocation?->locality : null;
                    $legacyCounty = trim((string) $accountUser->county);
                    $legacyCity = trim((string) $accountUser->city);
                    $primaryCountyId = $primaryLocality?->county_id ?? ($legacyCounty !== ''
                        ? $dealerCounties->firstWhere('slug', \Illuminate\Support\Str::slug($legacyCounty))?->id
                        : ($accountUser->county_id ?: $accountUser->dealerLocality?->county_id));
                    if (!$primaryLocality && $legacyCity === '' && (string) $accountUser->dealerLocality?->county_id === (string) $primaryCountyId) {
                        $primaryLocality = $accountUser->dealerLocality;
                    }
                }
            @endphp
            @if($dealerWorkLocationsAvailable)
                @include('account.partials.dealer-location-selects', [
                    'locationKind' => 'Primary',
                    'selectedCountyId' => $primaryCountyId,
                    'selectedLocality' => $primaryLocality,
                    'legacyCity' => $legacyCity,
                    'legacyLocation' => \App\Support\DealerLocation::label($legacyCity, $legacyCounty),
                ])
            @else
            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Județ</label>
                <input id="editCounty" type="text" value="{{ auth()->user()->county }}" @readonly($accountUser->user_type === 'dealer')
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Ex: Cluj">
            </div>

            <div>
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Oraș</label>
                <input id="editCity" type="text" value="{{ auth()->user()->city }}" @readonly($accountUser->user_type === 'dealer')
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Ex: Cluj-Napoca">
            </div>
            @endif

            <div class="md:col-span-2">
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Adresă</label>
                <input id="editAddress" type="text" value="{{ auth()->user()->address }}"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Stradă, număr">
            </div>

            @if($dealerWorkLocationsAvailable)
                @include('account.partials.dealer-secondary-location')
            @endif

            <div class="md:col-span-2">
                <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Descriere parc auto</label>
                <textarea id="editDealerDescription" rows="5" maxlength="3000"
                    class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                           bg-white dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm"
                    placeholder="Scrie câteva detalii despre parc, servicii, program sau avantajele pentru cumpărători.">{{ auth()->user()->dealer_description }}</textarea>
                <div class="mt-2 flex justify-end">
                    <span id="dealerDescriptionCounter" class="text-xs font-bold text-gray-500 dark:text-gray-400"></span>
                </div>
            </div>
        </div>

        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-4 dark:border-[#333333] dark:bg-[#1E1E1E]">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 items-center gap-4">
                    <div id="dealerLogoPreview"
                         data-initial="{{ $accountDealerInitial }}"
                         class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-gray-50 text-2xl font-black text-[#C81424] dark:border-[#333333] dark:bg-[#252525]">
                        @if($accountDealerLogoUrl)
                            <img src="{{ $accountDealerLogoUrl }}" alt="Logo {{ auth()->user()->company_name ?: 'parc auto' }}" class="h-full w-full object-cover object-center">
                        @else
                            <span>{{ $accountDealerInitial }}</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white">Logo parc auto</h4>
                        <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-gray-400">Logo-ul apare in cont si in cardul dealerului de pe pagina anuntului. Recomandat: imagine patrata, PNG/WebP, max 5MB.</p>
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:min-w-[260px]">
                    <input id="dealerLogoInput" type="file" accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-xs text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#C81424] file:px-3 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-[#94111B] dark:text-gray-300">
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <button type="button" onclick="uploadDealerLogo()"
                            class="inline-flex h-10 items-center justify-center rounded-lg bg-gray-900 px-4 text-xs font-bold uppercase text-white transition hover:bg-black dark:bg-white dark:text-gray-900">
                            Incarca logo
                        </button>
                        <button id="dealerLogoDeleteButton" type="button" onclick="deleteDealerLogo()"
                            class="{{ $accountDealerLogoUrl ? '' : 'hidden' }} inline-flex h-10 items-center justify-center rounded-lg border border-red-200 bg-red-50 px-4 text-xs font-bold uppercase text-red-700 transition hover:bg-red-100 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-200">
                            Sterge logo
                        </button>
                    </div>
                </div>
            </div>

            <div id="dealerLogoMsg" class="mt-3 hidden rounded-lg px-3 py-2 text-sm font-semibold"></div>
        </div>

        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-4 dark:border-[#333333] dark:bg-[#1E1E1E]">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h4 class="text-sm font-bold text-gray-900 dark:text-white">Galerie profil parc auto</h4>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pozele apar pe pagina publică a parcului auto. Poți adăuga maximum 12 imagini.</p>
                    @if(auth()->user()->dealer_public_url)
                        <a href="{{ auth()->user()->dealer_public_url }}" target="_blank" class="mt-2 inline-flex text-xs font-bold text-[#C81424] hover:text-[#94111B]">
                            Vezi pagina publică
                        </a>
                    @endif
                </div>

                <div class="flex flex-col gap-2 sm:min-w-[240px]">
                    <input id="dealerGalleryInput" type="file" accept="image/jpeg,image/png,image/webp" multiple
                        class="block w-full text-xs text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#C81424] file:px-3 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-[#94111B] dark:text-gray-300">
                    <button id="dealerGalleryUploadButton" type="button" onclick="uploadDealerGallery()"
                        class="inline-flex h-10 items-center justify-center rounded-lg bg-gray-900 px-4 text-xs font-bold uppercase text-white transition hover:bg-black disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-gray-900">
                        Încarcă poze
                    </button>
                </div>
            </div>

            <div id="dealerGalleryMsg" class="mt-3 hidden rounded-lg px-3 py-2 text-sm font-semibold"></div>

            <div id="dealerGalleryPreview" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach((auth()->user()->dealer_gallery_urls ?? []) as $index => $imageUrl)
                    <div class="relative overflow-hidden rounded-xl border border-gray-100 bg-gray-100 aspect-square dark:border-[#333] dark:bg-[#252525]" data-gallery-item="{{ $index }}">
                        <img src="{{ $imageUrl }}" alt="Imagine parc auto {{ $index + 1 }}" class="h-full w-full object-cover">
                        <button type="button" onclick="deleteDealerGalleryImage({{ $index }})"
                            class="absolute right-2 top-2 inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/70 text-white transition hover:bg-[#C81424]"
                            title="Șterge imaginea">
                            ×
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

                    <hr class="border-gray-100 dark:border-[#333333]">

                    <div>
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            Securitate
                        </h3>

                        <div class="md:w-1/2 pr-0 md:pr-3">
                            <label class="block mb-2 text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Parolă Nouă</label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 group-focus-within:text-[#C81424] transition-colors">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                    </svg>
                                </div>
                                <input id="editPassword" type="password" minlength="6" placeholder="Lasă gol dacă nu schimbi"
                                    class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-300 dark:border-[#404040]
                                           bg-gray-50 dark:bg-[#2C2C2C] text-gray-900 dark:text-white text-sm font-medium
                                           focus:ring-2 focus:ring-[#C81424]/20 focus:border-[#C81424] outline-none transition shadow-sm">
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 flex justify-start">
                        <button onclick="updateProfile()"
                            class="px-6 py-3 rounded-xl text-white font-bold text-sm tracking-wide
                                   bg-[#C81424] hover:bg-[#94111B]
                                   shadow-lg hover:shadow-red-500/20 active:scale-95 transition-all duration-200 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            Salvează Modificările
                        </button>
                    </div>
                </div>

           </div>
       </div>

   </div>

   @endif

</div>


<script>
let currentShareUrl = '';
let currentShareTitle = '';
const facebookAppId = @json(config('services.facebook.app_id'));
let accountFloatingMsgTimer = null;

function showAccountFloatingMessage(message, success = true) {
    const msg = document.getElementById("accountFloatingMsg");
    if (!msg) return;

    clearTimeout(accountFloatingMsgTimer);
    msg.classList.remove(
        "hidden",
        "bg-green-50/95",
        "text-green-800",
        "ring-green-200",
        "bg-red-50/95",
        "text-red-800",
        "ring-red-200"
    );
    msg.classList.add(
        success ? "bg-green-50/95" : "bg-red-50/95",
        success ? "text-green-800" : "text-red-800",
        success ? "ring-green-200" : "ring-red-200"
    );
    msg.textContent = message;
    msg.style.opacity = "1";
    msg.style.transform = "translateX(-50%) translateY(0)";

    accountFloatingMsgTimer = setTimeout(() => {
        msg.style.opacity = "0";
        msg.style.transform = "translateX(-50%) translateY(-8px)";
        setTimeout(() => msg.classList.add("hidden"), 250);
    }, 3500);
}

let deactivateContext = {
    button: null,
    url: null,
};

let deleteServiceContext = {
    button: null,
    url: null,
};

function setDeactivateModalStep(step) {
    const answerStep = document.getElementById('deactivateStepAnswer');
    const channelStep = document.getElementById('deactivateStepChannel');
    const description = document.getElementById('deactivateModalDescription');

    answerStep?.classList.toggle('hidden', step !== 'answer');
    channelStep?.classList.toggle('hidden', step !== 'channel');

    if (description) {
        description.textContent = step === 'channel'
            ? 'Mulțumim! Mai spune-ne doar unde ai vândut mașina.'
            : 'Răspunsul ne ajută să îmbunătățim iaAuto. Poți închide această fereastră și anunțul va fi dezactivat fără să completezi chestionarul.';
    }
}

function setDeactivateModalLoading(isLoading) {
    const modal = document.getElementById('deactivateModal');
    const loading = document.getElementById('deactivateModalLoading');
    const controls = modal?.querySelectorAll('button');

    loading?.classList.toggle('hidden', !isLoading);
    loading?.classList.toggle('flex', isLoading);
    controls?.forEach((control) => { control.disabled = isLoading; });
}

function hideDeactivateModal() {
    const modal = document.getElementById('deactivateModal');
    if (!modal) return;

    modal.classList.add('hidden');
    modal.classList.remove('flex');
    setDeactivateModalLoading(false);
    setDeactivateModalStep('answer');
    deactivateContext = { button: null, url: null };
}

function openDeactivateModal(btn) {
    const modal = document.getElementById('deactivateModal');
    if (!modal) return;

    deactivateContext = {
        button: btn,
        url: btn.getAttribute('data-url'),
    };
    setDeactivateModalStep('answer');
    setDeactivateModalLoading(false);
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.getElementById('deactivateModalClose')?.focus();
}

function setDeleteServiceModalLoading(isLoading) {
    const modal = document.getElementById('deleteServiceModal');
    const loading = document.getElementById('deleteServiceModalLoading');
    const actions = document.getElementById('deleteServiceModalActions');
    const controls = modal?.querySelectorAll('button');

    loading?.classList.toggle('hidden', !isLoading);
    loading?.classList.toggle('flex', isLoading);
    actions?.classList.toggle('hidden', isLoading);
    controls?.forEach((control) => { control.disabled = isLoading; });
}

function hideDeleteServiceModal() {
    const modal = document.getElementById('deleteServiceModal');
    if (!modal) return;

    modal.classList.add('hidden');
    modal.classList.remove('flex');
    setDeleteServiceModalLoading(false);
    deleteServiceContext = { button: null, url: null };
}

function openDeleteServiceModal(btn) {
    const modal = document.getElementById('deleteServiceModal');
    if (!modal) return;

    deleteServiceContext = {
        button: btn,
        url: btn.getAttribute('data-url'),
    };
    setDeleteServiceModalLoading(false);
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.getElementById('deleteServiceCancel')?.focus();
}

function finishDeleteServiceCard() {
    const id = deleteServiceContext.button?.getAttribute('data-id');
    const card = id ? document.getElementById('service-' + id) : null;

    if (card) {
        card.style.transition = '0.3s';
        card.style.opacity = '0';
        card.style.transform = 'scale(0.9)';
        setTimeout(() => card.remove(), 300);
    }
}

function submitDeleteService() {
    if (!deleteServiceContext.url) return;

    setDeleteServiceModalLoading(true);

    fetch(deleteServiceContext.url, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
        },
    })
        .then(async (response) => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.status !== 'deleted') {
                throw new Error(data.message || 'Anunțul nu a putut fi șters.');
            }
            return data;
        })
        .then((data) => {
            finishDeleteServiceCard();
            hideDeleteServiceModal();
            showAccountFloatingMessage(data.message || 'Anunțul a fost șters definitiv.', true);
        })
        .catch((error) => {
            setDeleteServiceModalLoading(false);
            showAccountFloatingMessage(error.message || 'Anunțul nu a putut fi șters.', false);
        });
}

function finishDeactivationCard() {
    const id = deactivateContext.button?.getAttribute('data-id');
    const card = id ? document.getElementById('service-' + id) : null;

    if (card) {
        card.style.transition = '0.3s';
        card.style.opacity = '0';
        card.style.transform = 'scale(0.96)';
        setTimeout(() => card.remove(), 300);
    }
}

function submitDeactivationFeedback(answer = null, soldOn = null, completionStatus = 'skipped') {
    if (!deactivateContext.url) return;

    setDeactivateModalLoading(true);

    fetch(deactivateContext.url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        },
        body: JSON.stringify({
            answer,
            sold_on: soldOn,
            completion_status: completionStatus,
        }),
    })
        .then(async (response) => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || 'Anunțul nu a putut fi dezactivat.');
            }
            return data;
        })
        .then((data) => {
            finishDeactivationCard();
            hideDeactivateModal();
            showAccountFloatingMessage(data.message || 'Anunțul a fost dezactivat.', true);
        })
        .catch((error) => {
            setDeactivateModalLoading(false);
            showAccountFloatingMessage(error.message || 'Anunțul nu a putut fi dezactivat.', false);
        });
}

function activateService(btn) {
    const url = btn.getAttribute('data-url');
    const id = btn.getAttribute('data-id');
    const card = document.getElementById('service-' + id);
    const originalContent = btn.innerHTML;

    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>`;

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
        },
    })
        .then(async (response) => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Anunțul nu a putut fi activat.');
            return data;
        })
        .then((data) => {
            if (card) {
                card.style.transition = '0.3s';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.96)';
                setTimeout(() => card.remove(), 300);
            }
            showAccountFloatingMessage(data.message || 'Anunțul a fost activat.', true);
        })
        .catch((error) => {
            btn.disabled = false;
            btn.innerHTML = originalContent;
            showAccountFloatingMessage(error.message || 'Anunțul nu a putut fi activat.', false);
        });
}

document.querySelectorAll('[data-deactivate-answer]').forEach((button) => {
    button.addEventListener('click', () => {
        const answer = button.getAttribute('data-deactivate-answer');
        if (answer === 'sold') {
            setDeactivateModalStep('channel');
            return;
        }

        submitDeactivationFeedback('not_sold', null, 'completed');
    });
});

document.querySelectorAll('[data-deactivate-channel]').forEach((button) => {
    button.addEventListener('click', () => {
        submitDeactivationFeedback('sold', button.getAttribute('data-deactivate-channel'), 'completed');
    });
});

document.getElementById('deactivateModalClose')?.addEventListener('click', () => {
    submitDeactivationFeedback(null, null, 'skipped');
});

document.getElementById('deactivateBackButton')?.addEventListener('click', () => {
    setDeactivateModalStep('answer');
});

document.getElementById('deleteServiceModalClose')?.addEventListener('click', hideDeleteServiceModal);
document.getElementById('deleteServiceCancel')?.addEventListener('click', hideDeleteServiceModal);

function refreshService(btn) {
    const url = btn.getAttribute('data-url');
    const originalContent = btn.innerHTML;

    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin h-4 w-4 text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>`;

    fetch(url, {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Content-Type": "application/json",
            "Accept": "application/json"
        }
    })
    .then(async res => {
        const data = await res.json().catch(() => ({}));

        if (res.ok && (data.status === "success" || data.success)) {
            window.location.reload();
            return;
        }

        alert(data.message || "Nu am putut reactualiza anunțul.");
        btn.innerHTML = originalContent;
        btn.disabled = false;
    })
    .catch(() => {
        alert("Eroare de conexiune.");
        btn.innerHTML = originalContent;
        btn.disabled = false;
    });
}

function setShareUrl(btn) {
    currentShareUrl = btn.dataset.url || '';
    currentShareTitle = btn.dataset.title || '';
}

function buildFacebookShareUrl(display = 'popup') {
    const quoteMessage = currentShareTitle
        ? `Uite acest anunț: ${currentShareTitle}. Ce părere ai?`
        : 'Uite acest anunț.';

    if (!facebookAppId) {
        const fallbackParams = new URLSearchParams({
            u: currentShareUrl,
            quote: quoteMessage
        });

        return 'https://www.facebook.com/sharer/sharer.php?' + fallbackParams.toString();
    }

    const params = new URLSearchParams({
        app_id: facebookAppId,
        display: display,
        href: currentShareUrl,
        quote: quoteMessage
    });

    return 'https://www.facebook.com/dialog/share?' + params.toString();
}

function shareFacebook() {
    if (!currentShareUrl) return;

    const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent || '')
        || ((navigator.platform || '') === 'MacIntel' && navigator.maxTouchPoints > 1);

    window.open(buildFacebookShareUrl(isMobile ? 'touch' : 'popup'), '_blank', 'noopener');
}

function shareWhatsapp() {
    if (!currentShareUrl) return;
    window.open(
        'https://api.whatsapp.com/send?text=' + encodeURIComponent((currentShareTitle ? currentShareTitle + ' - ' : '') + currentShareUrl),
        '_blank'
    );
}

function copyLink(btn) {
    if (!currentShareUrl) return;

    const done = () => {
        const original = btn.innerHTML;
        btn.innerHTML = `<svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>`;
        setTimeout(() => { btn.innerHTML = original; }, 900);
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(currentShareUrl).then(done).catch(done);
        return;
    }

    const textarea = document.createElement('textarea');
    textarea.value = currentShareUrl;
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand('copy');
    document.body.removeChild(textarea);
    done();
}

function toggleFavorite(serviceId, btn) {
    fetch("{{ route('favorite.toggle') }}", {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Content-Type": "application/json"
        },
        body: JSON.stringify({ service_id: serviceId })
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === "removed") {
            let card = document.getElementById("favorite-" + serviceId);
            card.style.transition = "0.4s";
            card.style.opacity = "0";
            card.style.transform = "scale(0.95)";
            setTimeout(() => card.remove(), 400);
            setTimeout(() => {
                if (document.querySelectorAll('.favorite-card').length === 0) {
                    document.getElementById('favoriteEmptyMsg').classList.remove('hidden');
                }
            }, 450);
        }
    });
}

function setDealerGalleryMessage(message, success = true) {
    const msg = document.getElementById("dealerGalleryMsg");
    showAccountFloatingMessage(message, success);
    if (!msg) return;

    msg.classList.remove("hidden", "bg-green-100", "text-green-700", "bg-red-100", "text-red-700");
    msg.classList.add(success ? "bg-green-100" : "bg-red-100", success ? "text-green-700" : "text-red-700");
    msg.textContent = message;
}

function setDealerLogoMessage(message, success = true) {
    const msg = document.getElementById("dealerLogoMsg");
    showAccountFloatingMessage(message, success);
    if (!msg) return;

    msg.classList.remove("hidden", "bg-green-100", "text-green-700", "bg-red-100", "text-red-700");
    msg.classList.add(success ? "bg-green-100" : "bg-red-100", success ? "text-green-700" : "text-red-700");
    msg.textContent = message;
}

function updateDealerDescriptionCounter() {
    const textarea = document.getElementById("editDealerDescription");
    const counter = document.getElementById("dealerDescriptionCounter");
    if (!textarea || !counter) return;

    const maxLength = Number(textarea.getAttribute("maxlength")) || 3000;
    const remaining = Math.max(0, maxLength - textarea.value.length);

    counter.textContent = `${remaining.toLocaleString("ro-RO")} caractere rămase`;
    counter.classList.toggle("text-[#C81424]", remaining <= 250);
    counter.classList.toggle("dark:text-red-300", remaining <= 250);
    counter.classList.toggle("text-gray-500", remaining > 250);
    counter.classList.toggle("dark:text-gray-400", remaining > 250);
}

function setProfileSavedMessage(message, success = true) {
    showAccountFloatingMessage(message, success);

    const msg = document.getElementById("profileSavedMsg");
    if (!msg) return;

    msg.classList.remove("hidden", "bg-green-100", "text-green-700", "bg-red-100", "text-red-700");
    msg.classList.add(success ? "bg-green-100" : "bg-red-100", success ? "text-green-700" : "text-red-700");
    msg.innerText = message;
    msg.style.opacity = "1";

    setTimeout(() => {
        msg.style.transition = "0.4s";
        msg.style.opacity = "0";
        setTimeout(() => msg.classList.add("hidden"), 400);
    }, 3000);
}

function renderDealerGallery(gallery = []) {
    const preview = document.getElementById("dealerGalleryPreview");
    if (!preview) return;

    preview.innerHTML = "";

    gallery.forEach((item) => {
        const wrapper = document.createElement("div");
        wrapper.className = "relative overflow-hidden rounded-xl border border-gray-100 bg-gray-100 aspect-square dark:border-[#333] dark:bg-[#252525]";
        wrapper.dataset.galleryItem = item.index;

        const image = document.createElement("img");
        image.src = item.url;
        image.alt = `Imagine parc auto ${Number(item.index) + 1}`;
        image.className = "h-full w-full object-cover";

        const button = document.createElement("button");
        button.type = "button";
        button.title = "Șterge imaginea";
        button.className = "absolute right-2 top-2 inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/70 text-white transition hover:bg-[#C81424]";
        button.textContent = "×";
        button.addEventListener("click", () => deleteDealerGalleryImage(item.index));

        wrapper.appendChild(image);
        wrapper.appendChild(button);
        preview.appendChild(wrapper);
    });
}

function renderDealerLogo(logo = null) {
    const preview = document.getElementById("dealerLogoPreview");
    const profileAvatar = document.getElementById("profileLogoAvatar");
    const deleteButton = document.getElementById("dealerLogoDeleteButton");
    if (!preview && !profileAvatar) return;

    const initial = preview?.dataset.initial || profileAvatar?.dataset.initial || "P";

    const renderTarget = (target) => {
        if (!target) return;
        target.innerHTML = "";

        if (logo && logo.url) {
            const image = document.createElement("img");
            image.src = logo.url;
            image.alt = "Logo parc auto";
            image.className = "h-full w-full object-cover object-center";
            target.appendChild(image);
            return;
        }

        const fallback = document.createElement("span");
        fallback.textContent = initial;
        target.appendChild(fallback);
    };

    renderTarget(preview);
    renderTarget(profileAvatar);

    if (profileAvatar) {
        const hasLogo = Boolean(logo && logo.url);
        const logoClasses = ["rounded-2xl", "border", "border-gray-200", "bg-white", "text-[#C81424]", "dark:border-[#333333]", "dark:bg-[#252525]"];
        const fallbackClasses = ["rounded-full", "bg-gradient-to-br", "from-[#C81424]", "to-[#5f0f14]", "text-white"];

        profileAvatar.classList.remove(...(hasLogo ? fallbackClasses : logoClasses));
        profileAvatar.classList.add(...(hasLogo ? logoClasses : fallbackClasses));
    }

    if (deleteButton) {
        deleteButton.classList.toggle("hidden", !(logo && logo.url));
    }
}

function slugifyDealerGalleryName(value) {
    return String(value || "parc-auto")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "") || "parc-auto";
}

function loadDealerGalleryImage(file) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        const objectUrl = URL.createObjectURL(file);

        image.onload = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(image);
        };

        image.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error("Imagine invalidă"));
        };

        image.src = objectUrl;
    });
}

function canvasToDealerGalleryBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

async function compressDealerGalleryFile(file, index) {
    if (!file.type?.startsWith("image/")) {
        return file;
    }

    try {
        const image = await loadDealerGalleryImage(file);
        const maxSide = 1600;
        const ratio = Math.min(1, maxSide / Math.max(image.naturalWidth || image.width, image.naturalHeight || image.height));
        const width = Math.max(1, Math.round((image.naturalWidth || image.width) * ratio));
        const height = Math.max(1, Math.round((image.naturalHeight || image.height) * ratio));
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d");

        canvas.width = width;
        canvas.height = height;
        context.drawImage(image, 0, 0, width, height);

        let blob = await canvasToDealerGalleryBlob(canvas, "image/webp", 0.84);
        let extension = "webp";

        if (!blob) {
            blob = await canvasToDealerGalleryBlob(canvas, "image/jpeg", 0.84);
            extension = "jpg";
        }

        if (!blob) {
            return file;
        }

        const companyName = document.getElementById("editCompanyName")?.value || @json(auth()->user()->company_name ?: auth()->user()->name);
        const filename = `${slugifyDealerGalleryName(companyName)}-${index + 1}.${extension}`;

        return new File([blob], filename, {
            type: blob.type || (extension === "webp" ? "image/webp" : "image/jpeg"),
            lastModified: Date.now()
        });
    } catch (error) {
        return file;
    }
}

async function compressDealerLogoFile(file) {
    if (!file.type?.startsWith("image/")) {
        return file;
    }

    try {
        const image = await loadDealerGalleryImage(file);
        const maxSide = 800;
        const ratio = Math.min(1, maxSide / Math.max(image.naturalWidth || image.width, image.naturalHeight || image.height));
        const width = Math.max(1, Math.round((image.naturalWidth || image.width) * ratio));
        const height = Math.max(1, Math.round((image.naturalHeight || image.height) * ratio));
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d");

        canvas.width = width;
        canvas.height = height;
        context.drawImage(image, 0, 0, width, height);

        let blob = await canvasToDealerGalleryBlob(canvas, "image/webp", 0.9);
        let extension = "webp";

        if (!blob) {
            blob = await canvasToDealerGalleryBlob(canvas, "image/png", 0.9);
            extension = "png";
        }

        if (!blob) {
            return file;
        }

        const companyName = document.getElementById("editCompanyName")?.value || @json(auth()->user()->company_name ?: auth()->user()->name);
        const filename = `${slugifyDealerGalleryName(companyName)}-logo.${extension}`;

        return new File([blob], filename, {
            type: blob.type || (extension === "webp" ? "image/webp" : "image/png"),
            lastModified: Date.now()
        });
    } catch (error) {
        return file;
    }
}

async function uploadDealerLogo() {
    const input = document.getElementById("dealerLogoInput");
    if (!input || !input.files.length) {
        setDealerLogoMessage("Alege o imagine pentru logo.", false);
        return;
    }

    if (!(await ensureDealerProfileReadyForUpload(setDealerLogoMessage))) {
        return;
    }

    setDealerLogoMessage("Optimizam logo-ul inainte de incarcare...");

    const formData = new FormData();
    const optimizedFile = await compressDealerLogoFile(input.files[0]);
    formData.append("dealer_logo", optimizedFile);

    fetch("{{ route('profile.dealerLogo.upload') }}", {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Accept": "application/json"
        },
        body: formData
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.success) {
            setDealerLogoMessage(data.message || "Nu am putut incarca logo-ul.", false);
            return;
        }

        input.value = "";
        renderDealerLogo(data.logo || null);
        setDealerLogoMessage("Logo-ul parcului auto a fost actualizat.");
    })
    .catch(() => setDealerLogoMessage("Eroare de conexiune la incarcarea logo-ului.", false));
}

function deleteDealerLogo() {
    if (!confirm("Sigur stergi logo-ul parcului auto?")) return;

    fetch("{{ route('profile.dealerLogo.delete') }}", {
        method: "DELETE",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Accept": "application/json"
        }
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.success) {
            setDealerLogoMessage(data.message || "Nu am putut sterge logo-ul.", false);
            return;
        }

        renderDealerLogo(null);
        setDealerLogoMessage("Logo-ul a fost sters.");
    })
    .catch(() => setDealerLogoMessage("Eroare de conexiune la stergerea logo-ului.", false));
}

async function uploadDealerGallery() {
    const input = document.getElementById("dealerGalleryInput");
    const button = document.getElementById("dealerGalleryUploadButton");
    if (!input || !button || button.disabled) return;

    const files = Array.from(input.files);
    if (!files.length) {
        setDealerGalleryMessage("Alege cel puțin o imagine.", false);
        return;
    }

    button.disabled = true;
    input.disabled = true;

    try {
        if (!(await ensureDealerProfileReadyForUpload(setDealerGalleryMessage))) return;

        setDealerGalleryMessage("Optimizăm imaginile înainte de încărcare...");

        const optimizedFiles = await Promise.all(files.map((file, index) => compressDealerGalleryFile(file, index)));
        const formData = new FormData();
        optimizedFiles.forEach((file) => formData.append("dealer_images[]", file));

        const res = await fetch("{{ route('profile.dealerGallery.upload') }}", {
            method: "POST",
            headers: {
                "X-CSRF-TOKEN": "{{ csrf_token() }}",
                "Accept": "application/json"
            },
            body: formData
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.success) {
            setDealerGalleryMessage(data.message || "Nu am putut încărca imaginile.", false);
            return;
        }

        input.value = "";
        renderDealerGallery(data.gallery || []);
        setDealerGalleryMessage("Galeria a fost actualizată.");
    } catch (error) {
        setDealerGalleryMessage("Eroare de conexiune la încărcarea imaginilor.", false);
    } finally {
        button.disabled = false;
        input.disabled = false;
    }
}

function deleteDealerGalleryImage(index) {
    if (!confirm("Sigur ștergi această imagine?")) return;

    fetch("{{ url('/profile/dealer-gallery') }}/" + index, {
        method: "DELETE",
        headers: {
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Accept": "application/json"
        }
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.success) {
            setDealerGalleryMessage(data.message || "Nu am putut șterge imaginea.", false);
            return;
        }

        renderDealerGallery(data.gallery || []);
        setDealerGalleryMessage("Imaginea a fost ștearsă.");
    })
    .catch(() => setDealerGalleryMessage("Eroare de conexiune la ștergerea imaginii.", false));
}

let currentAccountUserType = @json(auth()->user()->user_type ?? 'individual');
let dealerDowngradeConfirmed = false;
const dealerDowngradeWarning = "Atentie: trecerea de la Parc auto la Persoana fizica va sterge toate datele parcului auto, descrierea, logo-ul, imaginile din galerie si pagina publica a parcului. Anunturile raman in cont, dar vor fi afisate ca anunturi de persoana fizica. Continui?";

function confirmDealerDowngrade() {
    return window.confirm(dealerDowngradeWarning);
}

const primaryDealerLocationPicker = initializeDealerLocalityPicker("Primary");
const secondaryDealerLocationEditor = initializeSecondaryDealerLocationEditor();

function initializeDealerLocalityPicker(kind) {
    const prefix = "edit" + kind + "Dealer";
    const county = document.getElementById(prefix + "County");
    if (!county) return null;

    const locality = document.getElementById(prefix + "Locality");
    const status = document.getElementById(prefix + "LocalityStatus");
    const retry = document.getElementById(prefix + "LocalityRetry");
    const value = () => ({ county_id: county.value || null, locality_id: locality.value || null });
    let initial = value();
    let pending;

    async function loadLocalities() {
        pending?.abort();
        retry.hidden = true;
        status.textContent = "";
        locality.replaceChildren(new Option("Alege mai întâi județul", ""));
        locality.disabled = true;
        if (!county.value) return;

        const request = new AbortController();
        pending = request;
        status.textContent = "Se încarcă localitățile…";
        try {
            const url = county.dataset.localitiesUrl.replace("__county__", encodeURIComponent(county.value));
            const response = await fetch(url, { headers: { "Accept": "application/json" }, signal: request.signal });
            if (!response.ok) throw new Error();
            const choices = await response.json();
            if (request.signal.aborted) return;

            locality.replaceChildren(new Option("Alege localitatea", ""));
            for (const choice of choices) locality.add(new Option(choice.name, choice.id));
            locality.disabled = choices.length === 0;
            status.textContent = choices.length ? "" : "Județul selectat nu are localități disponibile.";
        } catch {
            if (request.signal.aborted) return;
            status.textContent = "Localitățile nu au putut fi încărcate.";
            retry.hidden = false;
        }
    }

    county.addEventListener("change", loadLocalities);
    retry.addEventListener("click", loadLocalities);

    return {
        value,
        changed() {
            return county.value !== (initial.county_id || "") || locality.value !== (initial.locality_id || "");
        },
        reset() {
            county.value = "";
            loadLocalities();
            initial = value();
        },
    };
}

function initializeSecondaryDealerLocationEditor() {
    const editor = document.getElementById("secondaryDealerLocationEditor");
    if (!editor) return null;

    const fields = document.getElementById("secondaryDealerLocationFields");
    const addButton = document.getElementById("addSecondaryDealerLocation");
    const removeButton = document.getElementById("removeSecondaryDealerLocation");
    const picker = initializeDealerLocalityPicker("Secondary");
    const validationStatus = document.getElementById("secondaryDealerLocationError");
    const inputs = {
        address: document.getElementById("editSecondaryDealerAddress"),
        county_id: document.getElementById("editSecondaryDealerCounty"),
        locality_id: document.getElementById("editSecondaryDealerLocality"),
        phone: document.getElementById("editSecondaryDealerPhone"),
    };

    function value() {
        if (fields.hidden) return null;

        return Object.fromEntries(Object.entries(inputs).map(([name, input]) => [name, input.value.trim() || null]));
    }

    let saved = value();

    function showFields(show) {
        fields.hidden = !show;
        addButton.hidden = show;
        addButton.setAttribute("aria-expanded", String(show));
    }

    function showErrors(errors = {}) {
        for (const [name, input] of Object.entries(inputs)) {
            input.setAttribute("aria-invalid", String(Boolean(errors[`secondary_location.${name}`])));
        }

        const message = Object.entries(errors)
            .find(([name]) => name === "secondary_location" || name.startsWith("secondary_location."))?.[1]?.[0] || "";
        validationStatus.textContent = message;
        validationStatus.hidden = !message;
        return message;
    }

    addButton.addEventListener("click", () => {
        showFields(true);
        inputs.address.focus();
    });
    removeButton.addEventListener("click", () => {
        showFields(false);
        showErrors();
        addButton.focus();
    });
    return {
        changes() {
            const current = value();
            return JSON.stringify(current) === JSON.stringify(saved) ? {} : { secondary_location: current };
        },
        markSaved(location) {
            saved = location;
        },
        reset() {
            for (const input of Object.values(inputs)) input.value = "";
            picker.reset();
            showFields(false);
            showErrors();
            saved = null;
        },
        showErrors,
    };
}

function buildProfilePayload({ includePassword = true, includeSecondaryLocation = true } = {}) {
    const userType = document.getElementById("editUserType")?.value || "individual";

    const payload = {
        name: document.getElementById("editName")?.value || "",
        email: document.getElementById("editEmail")?.value || "",
        password: includePassword ? (document.getElementById("editPassword")?.value || "") : "",
        user_type: userType,
        dealer_downgrade_confirmed: dealerDowngradeConfirmed,

        company_name: document.getElementById("editCompanyName")?.value || null,
        cui:          document.getElementById("editCui")?.value || null,
        phone:        document.getElementById("editDealerPhone")?.value || null,
        phone_2:      document.getElementById("editDealerPhone2")?.value || null,
        phone_3:      document.getElementById("editDealerPhone3")?.value || null,
        county:       document.getElementById("editCounty")?.value || null,
        city:         document.getElementById("editCity")?.value || null,
        address:      document.getElementById("editAddress")?.value || null,
        dealer_description: document.getElementById("editDealerDescription")?.value || null,
    };

    if (userType === "dealer" && primaryDealerLocationPicker) {
        const primaryLocation = primaryDealerLocationPicker.value();
        if (currentAccountUserType !== "dealer" || (includeSecondaryLocation && (primaryLocation.locality_id || primaryDealerLocationPicker.changed()))) {
            payload.primary_location = primaryLocation;
        }
    }

    // dacă nu e dealer, trimitem null (controller oricum golește)
    if (userType !== "dealer") {
        payload.company_name = null;
        payload.cui = null;
        payload.phone = null;
        payload.phone_2 = null;
        payload.phone_3 = null;
        payload.county = null;
        payload.city = null;
        payload.address = null;
        payload.dealer_description = null;
    } else if (includeSecondaryLocation && secondaryDealerLocationEditor) {
        Object.assign(payload, secondaryDealerLocationEditor.changes());
    }

    return payload;
}

function profileValidationMessage(data = {}) {
    const errors = data.errors || {};

    if (errors.email) {
        return "Emailul este utilizat de altcineva.";
    }

    if (errors.name) {
        return "Completeaza numele tau.";
    }

    if (errors.user_type) {
        return "Tip cont invalid.";
    }

    if (errors.company_name) {
        const companyNameMessage = String(errors.company_name[0] || "").toLowerCase();
        if (companyNameMessage.includes("taken") || companyNameMessage.includes("folosit") || companyNameMessage.includes("utilizat")) {
            return "Numele parcului este deja folosit.";
        }

        return "Completeaza numele parcului auto.";
    }

    if (errors.cui) {
        return "Completeaza CUI-ul parcului auto.";
    }

    if (errors.phone) {
        return "Completeaza telefonul parcului auto.";
    }

    const primaryLocationError = Object.entries(errors)
        .find(([field]) => field === "primary_location" || field.startsWith("primary_location."))?.[1]?.[0];
    if (primaryLocationError) return primaryLocationError;

    if (errors.county) {
        return "Completeaza judetul parcului auto.";
    }

    if (errors.city) {
        return "Completeaza orasul parcului auto.";
    }

    if (errors.address) {
        return "Completeaza adresa parcului auto.";
    }

    if (errors.dealer_description) {
        return "Descrierea parcului auto poate avea maximum 3000 de caractere.";
    }

    if (errors.password) {
        return "Parola trebuie sa aiba cel putin 6 caractere.";
    }

    return data.message || "Date invalide.";
}

async function submitProfileUpdate({ silent = false, includePassword = true } = {}) {
    const payload = buildProfilePayload({ includePassword, includeSecondaryLocation: !silent });
    const userType = payload.user_type;

    if (currentAccountUserType === "dealer" && userType === "individual" && !dealerDowngradeConfirmed) {
        if (!confirmDealerDowngrade()) {
            const message = "Actualizarea a fost anulata.";
            if (!silent) setProfileSavedMessage(message, false);
            return { success: false, message };
        }

        dealerDowngradeConfirmed = true;
        payload.dealer_downgrade_confirmed = true;
    }

    if (!silent) secondaryDealerLocationEditor?.showErrors();

    try {
        const res = await fetch("{{ route('profile.ajaxUpdate') }}", {
            method: "POST",
            headers: {
                "X-CSRF-TOKEN": "{{ csrf_token() }}",
                "Content-Type": "application/json",
                "Accept": "application/json"
            },
            body: JSON.stringify(payload)
        });

        let data;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error("Eroare server.");
        }

        if (data.requires_dealer_downgrade_confirmation) {
            if (confirmDealerDowngrade()) {
                dealerDowngradeConfirmed = true;
                return submitProfileUpdate({ silent, includePassword });
            }

            const message = "Actualizarea a fost anulata.";
            if (!silent) setProfileSavedMessage(message, false);
            return { success: false, message };
        }

        if (!res.ok || data.errors || !data.success) {
            const secondaryLocationError = silent ? "" : secondaryDealerLocationEditor?.showErrors(data.errors);
            const message = secondaryLocationError || profileValidationMessage(data);
            if (!silent) setProfileSavedMessage(message, false);
            return { success: false, message };
        }

        if (!silent) {
            setProfileSavedMessage("Modificările au fost salvate cu succes!");
        }

        currentAccountUserType = userType;
        dealerDowngradeConfirmed = false;

        if (userType !== "dealer") {
            primaryDealerLocationPicker?.reset();
            secondaryDealerLocationEditor?.reset();
        } else if (Object.hasOwn(payload, "secondary_location")) {
            secondaryDealerLocationEditor?.markSaved(payload.secondary_location);
        }

        if (includePassword) {
            const passEl = document.getElementById("editPassword");
            if (passEl) passEl.value = "";
        }

        return { success: true, message: data.message || "Profil actualizat cu succes!" };
    } catch (error) {
        const message = "Eroare de conexiune. Incearca din nou.";
        if (!silent) setProfileSavedMessage(message, false);
        return { success: false, message };
    }
}

async function ensureDealerProfileReadyForUpload(setMessage) {
    const notify = typeof setMessage === "function" ? setMessage : setProfileSavedMessage;
    const selectedUserType = document.getElementById("editUserType")?.value || "individual";

    if (selectedUserType !== "dealer") {
        notify("Selecteaza tipul de cont Parc auto inainte de upload.", false);
        return false;
    }

    if (currentAccountUserType === "dealer") {
        return true;
    }

    notify("Salvam datele parcului auto inainte de upload...");

    const result = await submitProfileUpdate({
        silent: true,
        includePassword: false
    });

    if (!result.success) {
        notify(result.message || "Completeaza datele obligatorii ale parcului auto inainte de upload.", false);
        return false;
    }

    notify("Datele parcului auto au fost salvate. Continuam incarcarea...");
    return true;
}

function updateProfile() {
    return submitProfileUpdate();
}

// Live Check + Dealer toggle
document.addEventListener("DOMContentLoaded", function () {

    // ===== Dealer fields toggle =====
    const userTypeSel = document.getElementById("editUserType");
    const dealerBox   = document.getElementById("dealerFieldsProfile");

    function refreshDealerBox() {
        if (!userTypeSel || !dealerBox) return;
        dealerBox.classList.toggle("hidden", userTypeSel.value !== "dealer");
    }

    if (userTypeSel && dealerBox) {
        let previousUserType = userTypeSel.value || currentAccountUserType;

        userTypeSel.addEventListener("change", function () {
            const nextUserType = userTypeSel.value || "individual";

            if (currentAccountUserType === "dealer" && previousUserType === "dealer" && nextUserType === "individual" && !dealerDowngradeConfirmed) {
                if (!confirmDealerDowngrade()) {
                    userTypeSel.value = "dealer";
                    refreshDealerBox();
                    return;
                }

                dealerDowngradeConfirmed = true;
            }

            if (nextUserType === "dealer") {
                dealerDowngradeConfirmed = false;
            }

            previousUserType = userTypeSel.value || nextUserType;
            refreshDealerBox();
        });
        refreshDealerBox(); // init
    }

    const dealerDescription = document.getElementById("editDealerDescription");
    if (dealerDescription) {
        dealerDescription.addEventListener("input", updateDealerDescriptionCounter);
        updateDealerDescriptionCounter();
    }

    // ===== Live check name =====
    const nameInput = document.getElementById("editName");
    const msgEl = document.getElementById("nameCheckMsg");
    const sugEl = document.getElementById("nameSuggestions");

    if (nameInput && msgEl && sugEl) {

    let timer = null;

    nameInput.addEventListener("input", function () {
        clearTimeout(timer);

        const name = this.value.trim();
        if (name.length < 3) {
            msgEl.innerHTML = "";
            sugEl.innerHTML = "";
            return;
        }

        timer = setTimeout(() => {
            fetch("{{ route('profile.checkName') }}", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": "{{ csrf_token() }}",
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({ name })
            })
            .then(res => res.json())
            .then(data => {
                if (data.available) {
                    msgEl.innerHTML =
                        `<span class='text-green-600 dark:text-green-400 flex items-center gap-1'>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            Numele este disponibil
                        </span>`;
                    sugEl.innerHTML = "";
                } else {
                    msgEl.innerHTML =
                        `<span class='text-red-600 dark:text-red-400 flex items-center gap-1'>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            Numele este deja folosit
                        </span>`;

                    let html = `<div class="mt-2 p-3 bg-gray-50 dark:bg-[#252525] rounded-lg border border-gray-100 dark:border-[#333333]">
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">Încearcă una din sugestii:</p>
                                    <div class="flex flex-wrap gap-2">`;

                    (data.suggestions || []).forEach(function (s) {
                        html += `<button type="button"
                                         class="px-2 py-1 text-xs font-medium bg-white dark:bg-[#2C2C2C] border border-gray-200 dark:border-[#404040] rounded hover:border-[#C81424] dark:hover:border-[#C81424] transition text-gray-700 dark:text-gray-300"
                                         onclick="useSuggestion('${String(s).replace(/'/g, "\\'")}')">
                                    ${s}
                                 </button>`;
                    });

                    html += `</div></div>`;
                    sugEl.innerHTML = html;
                }
            });
        }, 300);
    });
    }

    // ===== ADAUGAT: Live check pentru Nume Parc Auto (company_name) =====
    // (rulează doar dacă există inputul + e selectat dealer)
    const companyInput = document.getElementById("editCompanyName");
    const companyMsgEl = document.getElementById("companyCheckMsg");
    const companySugEl = document.getElementById("companySuggestions");

    let timerCompany = null;

    if (companyInput) {
        companyInput.addEventListener("input", function () {
            clearTimeout(timerCompany);

            // doar când e dealer
            if (userTypeSel && userTypeSel.value !== "dealer") {
                if (companyMsgEl) companyMsgEl.innerHTML = "";
                if (companySugEl) companySugEl.innerHTML = "";
                return;
            }

            const company_name = this.value.trim();
            if (company_name.length < 3) {
                if (companyMsgEl) companyMsgEl.innerHTML = "";
                if (companySugEl) companySugEl.innerHTML = "";
                return;
            }

            timerCompany = setTimeout(() => {
                fetch("{{ route('profile.checkCompanyName') }}", {
                    method: "POST",
                    headers: {
                        "X-CSRF-TOKEN": "{{ csrf_token() }}",
                        "Content-Type": "application/json",
                    },
                    body: JSON.stringify({ company_name })
                })
                .then(res => res.json())
                .then(data => {
                    if (!companyMsgEl || !companySugEl) return;

                    if (data.available) {
                        companyMsgEl.innerHTML =
                            `<span class='text-green-600 dark:text-green-400 flex items-center gap-1'>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                Numele parcului este disponibil
                            </span>`;
                        companySugEl.innerHTML = "";
                    } else {
                        companyMsgEl.innerHTML =
                            `<span class='text-red-600 dark:text-red-400 flex items-center gap-1'>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                Numele parcului este deja folosit
                            </span>`;

                        let html = `<div class="mt-2 p-3 bg-gray-50 dark:bg-[#252525] rounded-lg border border-gray-100 dark:border-[#333333]">
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">Încearcă una din sugestii:</p>
                                        <div class="flex flex-wrap gap-2">`;

                        (data.suggestions || []).forEach(function (s) {
                            html += `<button type="button"
                                             class="px-2 py-1 text-xs font-medium bg-white dark:bg-[#2C2C2C] border border-gray-200 dark:border-[#404040] rounded hover:border-[#C81424] dark:hover:border-[#C81424] transition text-gray-700 dark:text-gray-300"
                                             onclick="useCompanySuggestion('${String(s).replace(/'/g, "\\'")}')">
                                        ${s}
                                     </button>`;
                        });

                        html += `</div></div>`;
                        companySugEl.innerHTML = html;
                    }
                });
            }, 300);
        });
    }

});

// (păstrată exact cum ai avut-o)
function useSuggestion(name) {
    const input = document.getElementById("editName");
    const msgEl = document.getElementById("nameCheckMsg");
    const sugEl = document.getElementById("nameSuggestions");

    if (input) input.value = name;

    if (msgEl) {
        msgEl.innerHTML =
            `<span class='text-green-600 dark:text-green-400 flex items-center gap-1'>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                Numele este disponibil
            </span>`;
    }
    if (sugEl) sugEl.innerHTML = "";
}

// ===== ADAUGAT: sugestie pentru nume parc auto =====
function useCompanySuggestion(val) {
    const input = document.getElementById("editCompanyName");
    const msgEl = document.getElementById("companyCheckMsg");
    const sugEl = document.getElementById("companySuggestions");

    if (input) input.value = val;

    if (msgEl) {
        msgEl.innerHTML =
            `<span class='text-green-600 dark:text-green-400 flex items-center gap-1'>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                Numele parcului este disponibil
            </span>`;
    }
    if (sugEl) sugEl.innerHTML = "";
}

const conversationMessages = document.getElementById('conversationMessages');

function updateUnreadBadges(count) {
    document.querySelectorAll('[data-unread-badge]').forEach((badge) => {
        if (!badge) return;
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : count;
            badge.classList.remove('hidden');
            badge.classList.add('inline-flex');
        } else {
            badge.textContent = '';
            badge.classList.add('hidden');
            badge.classList.remove('inline-flex');
        }
    });
}

function appendNewMessages(messages) {
    if (!conversationMessages || !messages.length) return;

    messages.forEach((message) => {
        if (document.querySelector(`[data-message-id="${message.id}"]`)) return;
        conversationMessages.insertAdjacentHTML('beforeend', message.html);
        conversationMessages.dataset.lastMessageId = message.id;
    });

    conversationMessages.scrollTo({
        top: conversationMessages.scrollHeight,
        behavior: 'smooth',
    });
}

function pollConversation() {
    if (!conversationMessages || !window.activeConversationPollUrl) return;

    const afterId = conversationMessages.dataset.lastMessageId || 0;
    fetch(`${window.activeConversationPollUrl}?after_id=${afterId}`, {
        headers: { 'Accept': 'application/json' }
    })
        .then((response) => response.ok ? response.json() : null)
        .then((data) => {
            if (!data) return;
            appendNewMessages(data.messages || []);
            updateUnreadBadges(data.unread_count || 0);
        })
        .catch(() => {});
}

function deleteMessage(messageId) {
    if (!confirm('Ștergi acest mesaj?')) return;

    fetch(`${window.activeConversationDeleteBaseUrl}/${messageId}`, {
        method: 'DELETE',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': window.activeConversationCsrfToken,
        },
    })
        .then((response) => response.ok ? response.json() : Promise.reject())
        .then(() => {
            document.querySelector(`[data-message-id="${messageId}"]`)?.remove();
        })
        .catch(() => alert('Mesajul nu a putut fi sters.'));
}

if (conversationMessages) {
    conversationMessages.scrollTop = conversationMessages.scrollHeight;
    setInterval(pollConversation, 60000);
}
</script>


@endsection
