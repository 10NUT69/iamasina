<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\County;
use App\Models\Locality;
use App\Models\User;
use App\Services\UpdateDealerPublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DealerPublicUrlController extends Controller
{
    public function edit(Request $request, User $user): View
    {
        $currentPath = $user->dealer_public_path;
        abort_unless($currentPath, 404);

        [, $countySlug, $localitySlug] = explode('/', trim($currentPath, '/'));
        $dealerCounties = County::query()->orderBy('name')->get(['id', 'name', 'slug']);
        $county = $dealerCounties->firstWhere('slug', $countySlug);
        $locality = $user->dealerUrlLocality ?? $user->dealerLocality;
        if ($county && (
            (int) $locality?->county_id !== (int) $county->id
            || $locality?->slug !== $localitySlug
            || !in_array((int) $locality?->type, Locality::CITY_TYPES, true)
        )) {
            $matches = $county->localities()->cities()->where('slug', $localitySlug)->limit(2)->get();
            $locality = $matches->count() === 1 ? $matches->first() : null;
        }

        $hasOldInput = $request->session()->hasOldInput();
        $countyId = $hasOldInput ? filter_var(old('county_id'), FILTER_VALIDATE_INT) : $county?->id;
        $slug = old('dealer_slug', $user->dealer_route_slug);

        return view('admin.users.edit-dealer-url', [
            'dealer' => $user,
            'dealerCounties' => $dealerCounties,
            'selectedCountyId' => $dealerCounties->firstWhere('id', $countyId)?->id,
            'selectedLocality' => !$hasOldInput && $county ? $locality : null,
            'dealerSlug' => is_string($slug) ? $slug : '',
        ]);
    }

    public function update(Request $request, User $user, UpdateDealerPublicUrl $updateUrl): RedirectResponse
    {
        abort_unless($user->user_type === 'dealer' && $user->dealer_route_slug, 404);

        $validated = $request->validate([
            'county_id' => ['bail', 'required', 'integer', 'exists:counties,id'],
            'locality_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('localities', 'id')
                    ->where('county_id', $request->integer('county_id'))
                    ->whereIn('type', Locality::CITY_TYPES),
            ],
            'dealer_slug' => ['bail', 'required', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
        ], [
            'county_id.required' => 'Alege județul din catalog.',
            'county_id.integer' => 'Alege județul din catalog.',
            'county_id.exists' => 'Alege județul din catalog.',
            'locality_id.required' => 'Alege localitatea din județul selectat.',
            'locality_id.integer' => 'Alege localitatea din județul selectat.',
            'locality_id.exists' => 'Alege localitatea din județul selectat.',
            'dealer_slug.required' => 'Completează numele parcului în link.',
            'dealer_slug.string' => 'Introdu un nume de link valid.',
            'dealer_slug.max' => 'Numele din link poate avea cel mult 255 de caractere.',
            'dealer_slug.regex' => 'Folosește litere mici, cifre și cratime între cuvinte.',
        ]);

        $previousPath = $user->dealer_public_path;
        $dealer = $updateUrl->update($user, (int) $validated['county_id'], (int) $validated['locality_id'], $validated['dealer_slug']);
        $urlChanged = $dealer->dealer_public_path !== $previousPath;

        return redirect()->route('admin.users.dealer-url.edit', $dealer)
            ->with('success', $urlChanged
                ? 'Linkul public a fost actualizat. Adresa anterioară redirecționează permanent către cea nouă.'
                : 'Linkul public a fost salvat.');
    }
}
