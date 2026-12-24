<?php

namespace App\Http\Controllers;

use App\Models\DealerWorkLocation;
use App\Models\Locality;
use App\Models\User;
use App\Support\SitemapCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

class ProfileController extends Controller
{
    /**
     * ------------------------------------------------------------
     * UPDATE PROFIL (Name, Email, Password + Tip cont + Dealer fields)
     * ------------------------------------------------------------
     */
    public function ajaxUpdate(Request $request): JsonResponse
    {
        $user = Auth::user();

        return $user->getConnection()->transaction(function () use ($request, $user) {
            $lockedUser = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());

            return $this->saveProfile($request, $lockedUser);
        });
    }

    private function saveProfile(Request $request, User $user): JsonResponse
    {
        $isDealerDowngrade = $user->user_type === 'dealer' && $request->input('user_type') === 'individual';

        if ($isDealerDowngrade && ! $request->boolean('dealer_downgrade_confirmed')) {
            return response()->json([
                'success' => false,
                'requires_dealer_downgrade_confirmation' => true,
                'message' => 'Trecerea la persoană fizică șterge datele parcului auto, punctele de lucru, imaginile, sigla și pagina publică.',
            ], 422);
        }

        $dealerLogoToDelete = null;
        $dealerGalleryToDelete = [];
        $hasPublicDealerProfile = $user->user_type === 'dealer' && !empty($user->company_name);
        $dealerContactRequirement = $hasPublicDealerProfile ? 'nullable' : 'required';
        $userColumns = $this->userColumnAvailability([
            'phone_2',
            'phone_3',
            'dealer_description',
            'dealer_gallery',
            'dealer_logo',
            'dealer_tier',
        ]);

        $rules = [
            'name'      => 'required|string|max:100',
            'email'     => 'required|email|max:120|unique:users,email,' . $user->id,
            'password'  => 'nullable|min:6',
            'user_type' => 'required|in:individual,dealer',
            'primary_location' => 'prohibited',
            'secondary_location' => 'prohibited',
        ];

        // 🔥 DOAR pentru parc auto
        if ($request->user_type === 'dealer') {
            $rules = array_merge($rules, [
                'company_name' => 'required|string|max:150|unique:users,company_name,' . $user->id,
                'cui'          => [$dealerContactRequirement, 'string', 'max:32'],
                'phone'        => 'required|string|max:30',
                'address'      => [$dealerContactRequirement, 'string', 'max:255'],
                'primary_location' => [
                    Rule::requiredIf(!$hasPublicDealerProfile || $request->has('primary_location')),
                    'array:county_id,locality_id',
                ],
                'primary_location.county_id' => 'bail|required_with:primary_location|integer|exists:counties,id',
                'primary_location.locality_id' => [
                    'bail',
                    'required_with:primary_location',
                    'integer',
                    Rule::exists('localities', 'id')->where('county_id', $request->integer('primary_location.county_id')),
                ],
                'secondary_location' => [
                    'nullable',
                    'array:address,county_id,locality_id,phone',
                    'required_array_keys:address,county_id,locality_id,phone',
                ],
                'secondary_location.address' => 'required_with:secondary_location|string|max:255',
                'secondary_location.county_id' => 'bail|required_with:secondary_location|integer|exists:counties,id',
                'secondary_location.locality_id' => [
                    'bail',
                    'required_with:secondary_location',
                    'integer',
                    Rule::exists('localities', 'id')->where('county_id', $request->integer('secondary_location.county_id')),
                ],
                'secondary_location.phone' => 'required_with:secondary_location|string|max:30',
            ]);

            if ($userColumns['phone_2']) {
                $rules['phone_2'] = 'nullable|string|max:30';
            }

            if ($userColumns['phone_3']) {
                $rules['phone_3'] = 'nullable|string|max:30';
            }

            if ($userColumns['dealer_description']) {
                $rules['dealer_description'] = 'nullable|string|max:3000';
            }
        }

        $validated = $request->validate($rules, [
            'primary_location.required' => 'Alege județul și localitatea parcului auto.',
            'primary_location.county_id.required_with' => 'Alege județul punctului de lucru principal.',
            'primary_location.county_id.exists' => 'Alege un județ din listă.',
            'primary_location.locality_id.required_with' => 'Alege localitatea punctului de lucru principal.',
            'primary_location.locality_id.exists' => 'Alege o localitate din județul selectat.',
            'secondary_location.required_array_keys' => 'Completează adresa, județul, localitatea și telefonul punctului de lucru.',
            'secondary_location.locality_id.exists' => 'Alege o localitate din județul selectat.',
        ], [
            'secondary_location' => 'punct de lucru secundar',
            'secondary_location.address' => 'adresă secundară',
            'secondary_location.county_id' => 'județul punctului de lucru',
            'secondary_location.locality_id' => 'localitatea punctului de lucru',
            'secondary_location.phone' => 'telefonul punctului de lucru',
        ]);

        $savingDealer = $validated['user_type'] === 'dealer';
        $primarySelection = $validated['primary_location'] ?? null;
        $changesSecondaryLocation = $savingDealer && array_key_exists('secondary_location', $validated);
        $workLocationsTableExists = ($isDealerDowngrade || $savingDealer) && DealerWorkLocation::tableExists();

        if ($primarySelection && $hasPublicDealerProfile && !$workLocationsTableExists) {
            throw ValidationException::withMessages([
                'primary_location' => 'Locația principală va putea fi selectată după actualizarea bazei de date.',
            ]);
        }
        if ($changesSecondaryLocation && !$workLocationsTableExists && $validated['secondary_location'] !== null) {
            throw ValidationException::withMessages([
                'secondary_location' => 'Punctul de lucru secundar va putea fi salvat după actualizarea bazei de date.',
            ]);
        }

        $initializeRouteLocation = $savingDealer && $primarySelection && (!$hasPublicDealerProfile || (
            !$user->dealer_url_locality_id && $user->dealer_public_path === route('dealers.show', [
                'countySlug' => 'romania',
                'citySlug' => 'romania',
                'dealerSlug' => $user->dealer_route_slug,
            ], false)
        ));

        // date de bază
        $user->name      = $validated['name'];
        $user->email     = $validated['email'];
        $user->user_type = $validated['user_type'];

        // date firmă
        if ($savingDealer) {
            $user->fill(Arr::only($validated, ['company_name', 'cui', 'phone', 'address']));

            if ($initializeRouteLocation) {
                $locality = Locality::query()->with('county')->findOrFail($primarySelection['locality_id']);
                $user->setDealerRouteLocation($locality);
            }

            if ($userColumns['phone_2']) {
                $user->phone_2 = $validated['phone_2'] ?? null;
            }

            if ($userColumns['phone_3']) {
                $user->phone_3 = $validated['phone_3'] ?? null;
            }

            if ($userColumns['dealer_description']) {
                $user->dealer_description = $validated['dealer_description'] ?? null;
            }
        } else {
            // curățăm datele dacă revine la persoană fizică
            $user->company_name = null;
            $user->cui = $user->phone = $user->address = null;
            if ($isDealerDowngrade) {
                $user->setDealerRouteLocation(null);
            }

            if ($userColumns['phone_2']) {
                $user->phone_2 = null;
            }

            if ($userColumns['phone_3']) {
                $user->phone_3 = null;
            }

            if ($userColumns['dealer_description']) {
                $user->dealer_description = null;
            }

            if ($userColumns['dealer_gallery']) {
                $dealerGalleryToDelete = array_values($user->dealer_gallery ?: []);
                $user->dealer_gallery = null;
            }

            if ($userColumns['dealer_logo']) {
                $dealerLogoToDelete = $user->dealer_logo;
                $user->dealer_logo = null;
            }

            if ($userColumns['dealer_tier']) {
                $user->dealer_tier = User::DEALER_TIER_STANDARD;
            }
        }

        // Update password ONLY if provided
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();
        $emailChanged = $user->wasChanged('email');
        if ($emailChanged) {
            $user->getConnection()->afterCommit(fn () => $user->sendEmailVerificationNotification());
        }
        if ($initializeRouteLocation) {
            $user->getConnection()->afterCommit(fn () => SitemapCache::forgetRecent());
        }

        if ($workLocationsTableExists && $savingDealer) {
            if ($primarySelection) {
                $user->dealerWorkLocations()->upsert([
                    'position' => DealerWorkLocation::PRIMARY_POSITION,
                    'locality_id' => $primarySelection['locality_id'],
                    'address' => (string) $user->address,
                    'phone' => $user->phone,
                ], ['user_id', 'position'], ['locality_id', 'address', 'phone']);
            } elseif ($user->wasChanged(['address', 'phone'])) {
                $user->primaryDealerLocation()->update(['address' => (string) $user->address, 'phone' => $user->phone]);
            }
        }

        if ($workLocationsTableExists && $isDealerDowngrade) {
            $user->dealerWorkLocations()->delete();
        } elseif ($workLocationsTableExists && $changesSecondaryLocation) {
            $secondaryLocation = $validated['secondary_location'];

            if ($secondaryLocation === null) {
                $user->secondaryDealerLocation()->delete();
            } else {
                $user->dealerWorkLocations()->upsert([
                    'position' => DealerWorkLocation::SECONDARY_POSITION,
                    'locality_id' => $secondaryLocation['locality_id'],
                    'address' => $secondaryLocation['address'],
                    'phone' => $secondaryLocation['phone'],
                ], ['user_id', 'position'], ['locality_id', 'address', 'phone']);
            }
        }

        if ($dealerLogoToDelete || $dealerGalleryToDelete) {
            $user->getConnection()->afterCommit(function () use ($user, $dealerLogoToDelete, $dealerGalleryToDelete) {
                if ($dealerLogoToDelete) {
                    $this->deleteDealerLogoFile($user, $dealerLogoToDelete);
                }

                if ($dealerGalleryToDelete) {
                    $this->deleteDealerGalleryFiles($user, $dealerGalleryToDelete);
                }
            });
        }

        return response()->json([
            'success' => true,
            'email_changed' => $emailChanged,
            'message' => $emailChanged
                ? 'Profil salvat. Verifică noua adresă de email pentru a o confirma.'
                : 'Profil actualizat cu succes!',
            'dealer_public_url' => $initializeRouteLocation ? $user->dealer_public_url : null,
        ]);
    }

    public function uploadDealerGallery(Request $request)
    {
        $user = Auth::user();

        abort_unless($user && $user->user_type === 'dealer', 403);

        if (! $this->userHasColumn('dealer_gallery')) {
            return response()->json([
                'success' => false,
                'message' => 'Galeria dealerului nu este disponibilă momentan.',
                'gallery' => [],
            ], 422);
        }

        $request->validate([
            'dealer_images' => 'required|array|max:12',
            'dealer_images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:15360',
        ], [
            'dealer_images.*.max' => 'Una dintre imagini este prea mare (max 15MB).',
        ]);

        $gallery = array_values($user->dealer_gallery ?: []);
        $remainingSlots = max(0, 12 - count($gallery));

        if ($remainingSlots === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Galeria poate conține maximum 12 imagini.',
                'gallery' => $this->dealerGalleryPayload($user),
            ], 422);
        }

        $directory = public_path('storage/dealers/' . $user->id);
        File::ensureDirectoryExists($directory);
        $canOptimizeOnServer = extension_loaded('gd');
        $manager = $canOptimizeOnServer ? new ImageManager(new Driver()) : null;
        $targetExtension = $canOptimizeOnServer ? $this->targetDealerGalleryExtension() : null;
        $baseName = Str::limit($this->dealerGalleryBaseName($user), 100, '');
        $storedCount = 0;

        foreach (array_slice($request->file('dealer_images', []), 0, $remainingSlots) as $image) {
            if (!$image->isValid()) {
                continue;
            }

            $extension = $targetExtension ?: $this->uploadedDealerGalleryExtension($image);
            $filename = $baseName . '-' . Str::uuid() . '.' . $extension;
            $targetPath = $directory . DIRECTORY_SEPARATOR . $filename;

            try {
                if ($manager) {
                    $processedImage = $manager->read($image->getRealPath())->scaleDown(1600);

                    if ($extension === 'webp') {
                        $processedImage->toWebp(84)->save($targetPath);
                    } else {
                        $processedImage->toJpeg(84)->save($targetPath);
                    }
                } else {
                    $image->move($directory, $filename);
                }

                $gallery[] = 'dealers/' . $user->id . '/' . $filename;
                $storedCount++;
            } catch (Throwable $exception) {
                Log::warning('Dealer gallery image processing failed.', [
                    'user_id' => $user->id,
                    'company_name' => $user->company_name,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        if ($storedCount === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Nu am putut procesa imaginile încărcate.',
                'gallery' => $this->dealerGalleryPayload($user),
            ], 422);
        }

        $user->dealer_gallery = array_values($gallery);
        $user->save();

        return response()->json([
            'success' => true,
            'gallery' => $this->dealerGalleryPayload($user),
        ]);
    }

    public function deleteDealerGalleryImage(int $index)
    {
        $user = Auth::user();

        abort_unless($user && $user->user_type === 'dealer', 403);

        if (! $this->userHasColumn('dealer_gallery')) {
            return response()->json([
                'success' => false,
                'message' => 'Galeria dealerului nu este disponibilă momentan.',
                'gallery' => [],
            ], 422);
        }

        $gallery = array_values($user->dealer_gallery ?: []);
        if (!isset($gallery[$index])) {
            return response()->json([
                'success' => false,
                'message' => 'Imaginea nu a fost găsită.',
                'gallery' => $this->dealerGalleryPayload($user),
            ], 404);
        }

        $path = $gallery[$index];
        unset($gallery[$index]);
        $gallery = array_values($gallery);

        $this->deleteDealerMediaFile($user, $path);

        $user->dealer_gallery = $gallery;
        $user->save();

        return response()->json([
            'success' => true,
            'gallery' => $this->dealerGalleryPayload($user),
        ]);
    }

    public function uploadDealerLogo(Request $request)
    {
        $user = Auth::user();

        abort_unless($user && $user->user_type === 'dealer', 403);

        if (! $this->userHasColumn('dealer_logo')) {
            return response()->json([
                'success' => false,
                'message' => 'Logo-ul parcului auto nu este disponibil momentan.',
                'logo' => $this->dealerLogoPayload($user),
            ], 422);
        }

        $request->validate([
            'dealer_logo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'dealer_logo.max' => 'Logo-ul este prea mare (max 5MB).',
        ]);

        $logo = $request->file('dealer_logo');
        if (! $logo || ! $logo->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'Logo-ul incarcat nu este valid.',
                'logo' => $this->dealerLogoPayload($user),
            ], 422);
        }

        $directory = public_path('storage/dealers/' . $user->id);
        File::ensureDirectoryExists($directory);
        $canOptimizeOnServer = extension_loaded('gd');
        $manager = $canOptimizeOnServer ? new ImageManager(new Driver()) : null;
        $extension = $manager ? $this->targetDealerLogoExtension() : $this->uploadedDealerGalleryExtension($logo);
        $filename = $this->dealerLogoFileName($user, $extension);
        $targetPath = $directory . DIRECTORY_SEPARATOR . $filename;
        $oldLogo = $user->dealer_logo;

        try {
            if ($manager) {
                $processedImage = $manager->read($logo->getRealPath())->scaleDown(width: 800, height: 800);

                if ($extension === 'webp') {
                    $processedImage->toWebp(90)->save($targetPath);
                } else {
                    $processedImage->toPng()->save($targetPath);
                }
            } else {
                $logo->move($directory, $filename);
            }
        } catch (Throwable $exception) {
            Log::warning('Dealer logo processing failed.', [
                'user_id' => $user->id,
                'company_name' => $user->company_name,
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Nu am putut procesa logo-ul incarcat.',
                'logo' => $this->dealerLogoPayload($user),
            ], 422);
        }

        $newLogo = 'dealers/' . $user->id . '/' . $filename;
        $user->dealer_logo = $newLogo;

        try {
            $user->save();
        } catch (Throwable $exception) {
            File::delete($targetPath);
            $user->dealer_logo = $oldLogo;

            Log::error('Dealer logo database save failed.', [
                'user_id' => $user->id,
                'company_name' => $user->company_name,
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Logo-ul a fost procesat, dar nu a putut fi salvat.',
                'logo' => $this->dealerLogoPayload($user),
            ], 500);
        }

        $this->deleteDealerLogoFile($user, $oldLogo);

        return response()->json([
            'success' => true,
            'logo' => $this->dealerLogoPayload($user),
        ]);
    }

    public function deleteDealerLogo()
    {
        $user = Auth::user();

        abort_unless($user && $user->user_type === 'dealer', 403);

        if (! $this->userHasColumn('dealer_logo')) {
            return response()->json([
                'success' => false,
                'message' => 'Logo-ul parcului auto nu este disponibil momentan.',
                'logo' => null,
            ], 422);
        }

        $oldLogo = $user->dealer_logo;
        $user->dealer_logo = null;

        try {
            $user->save();
        } catch (Throwable $exception) {
            $user->dealer_logo = $oldLogo;

            Log::error('Dealer logo delete save failed.', [
                'user_id' => $user->id,
                'company_name' => $user->company_name,
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Logo-ul nu a putut fi sters.',
                'logo' => $this->dealerLogoPayload($user),
            ], 500);
        }

        $this->deleteDealerLogoFile($user, $oldLogo);

        return response()->json([
            'success' => true,
            'logo' => $this->dealerLogoPayload($user),
        ]);
    }

    private function dealerGalleryPayload(User $user): array
    {
        if (! $this->userHasColumn('dealer_gallery')) {
            return [];
        }

        return collect($user->dealer_gallery ?: [])
            ->values()
            ->map(fn ($path, $index) => [
                'index' => $index,
                'path' => $path,
                'url' => asset('storage/' . ltrim($path, '/')),
            ])
            ->all();
    }

    private function dealerLogoPayload(User $user): ?array
    {
        if (! $this->userHasColumn('dealer_logo') || empty($user->dealer_logo)) {
            return null;
        }

        return [
            'path' => $user->dealer_logo,
            'url' => asset('storage/' . ltrim($user->dealer_logo, '/')),
        ];
    }

    private function targetDealerGalleryExtension(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'jpg';
    }

    private function targetDealerLogoExtension(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'png';
    }

    private function dealerGalleryBaseName(User $user): string
    {
        return Str::slug($user->company_name ?: $user->name ?: 'parc-auto') ?: 'parc-auto';
    }

    private function uploadedDealerGalleryExtension($image): string
    {
        $extension = strtolower($image->getClientOriginalExtension() ?: $image->guessExtension() ?: 'jpg');

        return preg_replace('/[^a-z0-9]/', '', $extension) ?: 'jpg';
    }

    private function dealerLogoFileName(User $user, string $extension): string
    {
        $baseName = $this->dealerGalleryBaseName($user);
        $stamp = now()->format('YmdHis');
        $suffix = Str::lower(Str::random(6));

        return "{$baseName}-logo-{$stamp}-{$suffix}.{$extension}";
    }

    private function deleteDealerLogoFile(User $user, ?string $path): void
    {
        $this->deleteDealerMediaFile($user, $path);
    }

    private function deleteDealerGalleryFiles(User $user, array $paths): void
    {
        foreach ($paths as $path) {
            $this->deleteDealerMediaFile($user, is_string($path) ? $path : null);
        }
    }

    private function deleteDealerMediaFile(User $user, ?string $path): void
    {
        if (! $path || ! Str::startsWith($path, 'dealers/' . $user->id . '/')) {
            return;
        }

        $dealerDirectory = realpath(public_path('storage/dealers/' . $user->id));
        $targetPath = realpath(public_path('storage/' . $path));

        if (! $dealerDirectory || ! $targetPath || ! is_file($targetPath)) {
            return;
        }

        $dealerDirectory = rtrim($dealerDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (! Str::startsWith($targetPath, $dealerDirectory)) {
            return;
        }

        File::delete($targetPath);
    }

    private function userHasColumn(string $column): bool
    {
        return $this->userColumnAvailability([$column])[$column];
    }

    private function userColumnAvailability(array $columns): array
    {
        static $cache = [];

        foreach ($columns as $column) {
            $cache[$column] ??= Schema::hasColumn('users', $column);
        }

        return collect($columns)
            ->mapWithKeys(fn ($column) => [$column => $cache[$column]])
            ->all();
    }

    /**
     * ------------------------------------------------------------
     * LIVE CHECK — Name (PROFILE)
     * ------------------------------------------------------------
     */
    public function checkName(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100'
        ]);

        return response()->json([
            'available'   => true,
            'suggestions' => []
        ]);
    }

    /**
     * ------------------------------------------------------------
     * LIVE CHECK — Company Name (PROFILE) ✅ (parc auto)
     * ------------------------------------------------------------
     * Ruta trebuie să fie: profile.checkCompanyName
     * și URL: /profile/check-company-name
     */
    public function checkCompanyName(Request $request)
    {
        $request->validate([
            'company_name' => 'required|string|max:150'
        ]);

        $company = trim($request->company_name);

        // Excludem userul curent
        $exists = User::where('company_name', $company)
            ->where('id', '!=', Auth::id())
            ->exists();

        if (!$exists) {
            return response()->json([
                'available'   => true,
                'suggestions' => []
            ]);
        }

        return response()->json([
            'available'   => false,
            'suggestions' => $this->generateCompanySuggestions($company),
        ]);
    }

    private function generateCompanySuggestions($company)
    {
        $base = preg_replace('/\s+/', ' ', trim($company));

        return [
            $base . ' Auto',
            $base . ' Group',
            $base . ' SRL',
            $base . ' Premium',
            $base . ' ' . rand(1, 99),
        ];
    }

    /**
     * ------------------------------------------------------------
     * LIVE CHECK — Email (PROFILE)
     * ------------------------------------------------------------
     */
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:120'
        ]);

        $email = trim($request->email);

        $exists = User::where('email', $email)
            ->where('id', '!=', Auth::id())
            ->exists();

        return response()->json([
            'available' => !$exists,
            'message'   => $exists ? 'Emailul este deja utilizat.' : 'Emailul este disponibil.'
        ]);
    }

    /**
     * ------------------------------------------------------------
     * LIVE CHECK — Name (REGISTER)
     * ------------------------------------------------------------
     */
    public function checkNameRegister(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100'
        ]);

        return response()->json([
            'available'   => true,
            'suggestions' => []
        ]);
    }

    /**
     * ------------------------------------------------------------
     * LIVE CHECK — Email (REGISTER)
     * ------------------------------------------------------------
     */
    public function checkEmailRegister(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:120'
        ]);

        $email = trim($request->email);

        $exists = User::where('email', $email)->exists();

        if ($exists) {
            return response()->json([
                'available' => false,
                'message'   => 'Emailul este deja utilizat.'
            ]);
        }

        return response()->json([
            'available' => true,
            'message'   => 'Emailul este disponibil.'
        ]);
    }

    /**
     * ------------------------------------------------------------
     * PRIVATE — Generate username suggestions
     * ------------------------------------------------------------
     */
    private function generateSuggestions($name)
    {
        return [
            $name . rand(1, 99),
            $name . '_' . rand(100, 999),
            $name . date('Y'),
            strtolower($name) . '_official',
            'real_' . strtolower($name),
        ];
    }
}
