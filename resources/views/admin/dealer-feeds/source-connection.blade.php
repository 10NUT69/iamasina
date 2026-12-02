@php
    $plusAutoSelected = $selectedProfile === \App\Models\DealerFeedSource::PLUS_AUTO_PROFILE;
    $tokenSaved = $source?->isPlusAuto() && $source->getRawOriginal('api_token');
@endphp

<div x-show="profile !== 'plus-auto-api'" @if ($plusAutoSelected) style="display: none" @endif>
    <x-input-label for="url" value="Linkul complet al feedului" />
    <x-text-input id="url" name="url" type="url" :value="$source?->isPlusAuto() ? null : $source?->url"
                  placeholder="https://..." class="mt-1 block w-full" maxlength="4096" autocomplete="off" spellcheck="false"
                  x-bind:disabled="profile === 'plus-auto-api'" x-bind:required="profile !== 'plus-auto-api'"
                  :disabled="$plusAutoSelected" :required="! $plusAutoSelected" />
    <x-input-error :messages="$errors->get('url')" class="mt-1" />
</div>
<div x-show="profile === 'plus-auto-api'" @unless ($plusAutoSelected) style="display: none" @endunless>
    <x-input-label for="api_token" value="Token API Plus-Auto" />
    <x-text-input id="api_token" name="api_token" type="password" class="mt-1 block w-full" maxlength="1024"
                  autocomplete="new-password" spellcheck="false" x-bind:disabled="profile !== 'plus-auto-api'"
                  x-bind:required="profile === 'plus-auto-api' && @js(! $tokenSaved)"
                  :disabled="! $plusAutoSelected" :required="$plusAutoSelected && ! $tokenSaved" />
    @if ($tokenSaved)
        <p class="mt-1 text-sm text-slate-600">Tokenul este salvat. Completează câmpul doar ca să-l înlocuiești.</p>
    @endif
    <p class="mt-1 text-sm text-slate-600">Sincronizarea autoturismelor pornește după primul import publicat.</p>
    <x-input-error :messages="$errors->get('api_token')" class="mt-1" />
</div>
