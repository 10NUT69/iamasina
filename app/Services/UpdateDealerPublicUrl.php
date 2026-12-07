<?php

namespace App\Services;

use App\Models\DealerUrlAlias;
use App\Models\Locality;
use App\Models\User;
use App\Support\SitemapCache;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class UpdateDealerPublicUrl
{
    public function update(User $user, int $countyId, int $localityId, string $slug): User
    {
        $connection = $user->getConnection();

        try {
            return $connection->transaction(function () use ($user, $countyId, $localityId, $slug, $connection) {
                $dealer = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
                $previousSlug = $dealer->dealer_route_slug;
                abort_unless($previousSlug !== null, 404);

                $locality = Locality::query()->cities()->with('county')
                    ->where('county_id', $countyId)
                    ->find($localityId);
                if (!$locality?->slug || !$locality->county?->slug) {
                    throw ValidationException::withMessages([
                        'locality_id' => 'Alege o localitate din județul selectat.',
                    ]);
                }

                if ($slug === DealerUrlAlias::BEST_AUTO_LEGACY_SLUG) {
                    throw ValidationException::withMessages(['dealer_slug' => 'Această parte de URL este rezervată.']);
                }

                if ($slug !== $previousSlug) {
                    if (DealerUrlAlias::isReserved($slug) || User::findDealerByRouteSlug($slug)) {
                        throw ValidationException::withMessages([
                            'dealer_slug' => 'Această parte de URL este deja folosită sau rezervată pentru o redirecționare.',
                        ]);
                    }

                    DealerUrlAlias::query()->create(['user_id' => $dealer->id, 'slug' => $previousSlug]);
                }

                $dealer->dealer_slug = $slug;
                $dealer->dealer_url_locality_id = $locality->id;
                if ($dealer->isDirty()) {
                    $dealer->save();
                    $connection->afterCommit(fn () => SitemapCache::forgetRecent());
                }

                return $dealer->setRelation('dealerUrlLocality', $locality);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'dealer_slug' => 'Această parte de URL este deja folosită sau rezervată pentru o redirecționare.',
            ]);
        }
    }
}
