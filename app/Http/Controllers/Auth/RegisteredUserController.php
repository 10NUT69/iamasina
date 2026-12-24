<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\County;
use App\Models\Locality;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register', [
            'dealerCounties' => County::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function checkCompanyName(Request $request)
    {
        $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
        ], [
            'company_name.required' => 'Completează numele parcului auto.',
            'company_name.max' => 'Numele parcului auto poate avea maximum 255 de caractere.',
        ]);

        $companyName = trim((string) $request->input('company_name'));
        $exists = User::query()
            ->where('company_name', $companyName)
            ->exists();

        return response()->json([
            'available' => ! $exists,
            'suggestions' => $exists ? $this->companyNameSuggestions($companyName) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_type' => ['required', 'in:individual,dealer'],

            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],

            'company_name' => ['exclude_unless:user_type,dealer', 'required', 'string', 'max:255', Rule::unique('users', 'company_name')],
            'cui' => ['exclude_unless:user_type,dealer', 'nullable', 'string', 'max:32'],
            'phone' => ['exclude_unless:user_type,dealer', 'required', 'string', 'max:32'],
            'county_id' => ['exclude_unless:user_type,dealer', 'bail', 'required_with:locality_id', 'nullable', 'integer', 'exists:counties,id'],
            'locality_id' => [
                'exclude_unless:user_type,dealer',
                'bail',
                'required_with:county_id',
                'nullable',
                'integer',
                Rule::exists('localities', 'id')
                    ->where('county_id', $request->integer('county_id'))
                    ->whereIn('type', Locality::CITY_TYPES),
            ],
            'address' => ['exclude_unless:user_type,dealer', 'nullable', 'string', 'max:255'],
        ], [
            'company_name.required' => 'Completează numele parcului auto.',
            'company_name.unique' => 'Numele parcului auto este deja folosit.',
            'company_name.max' => 'Numele parcului auto poate avea maximum 255 de caractere.',
            'phone.required' => 'Completează numărul de telefon al parcului auto.',
            'county_id.required_with' => 'Alege județul parcului auto.',
            'county_id.integer' => 'Alege un județ din listă.',
            'county_id.exists' => 'Alege un județ din listă.',
            'locality_id.required_with' => 'Alege localitatea parcului auto.',
            'locality_id.integer' => 'Alege o localitate din județul selectat.',
            'locality_id.exists' => 'Alege o localitate din județul selectat.',
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $user = new User(Arr::except($validated, ['county_id', 'locality_id']));

        if (isset($validated['locality_id'])) {
            $locality = Locality::query()->with('county')->findOrFail($validated['locality_id']);
            $user->setDealerRouteLocation($locality);
        }

        $user->save();

        event(new Registered($user));
        Auth::login($user);

        return redirect()->route('services.index')->with('success',
            'Contul a fost creat. Verifică emailul pentru a confirma adresa. Poți publica deja anunțuri.');
    }

    private function companyNameSuggestions(string $companyName): array
    {
        $base = preg_replace('/\s+/', ' ', trim($companyName));

        return [
            $base . ' Auto',
            $base . ' Group',
            $base . ' SRL',
            $base . ' Premium',
            $base . ' ' . rand(1, 99),
        ];
    }
}
