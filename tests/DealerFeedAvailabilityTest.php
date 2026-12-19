<?php

use App\Http\Controllers\ServiceController;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedSource;
use App\Models\Service;
use App\Models\User;
use App\Services\DealerFeedImport;
use App\Services\DealerFeedPreview;
use App\Services\DealerFeedTrialImport;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

final class DealerFeedAvailabilityTest extends TestCase
{
    private DealerFeedSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config([
            'database.default' => 'feed_test',
            'database.connections.feed_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Storage::fake('public');
        DB::statement('CREATE TABLE users (id INTEGER, user_type TEXT, is_active INTEGER)');
        DB::statement('CREATE TABLE dealer_feed_sources (id INTEGER, dealer_id INTEGER, profile TEXT, mapping TEXT)');
        DB::statement('CREATE TABLE dealer_feed_trials (id INTEGER, listing_id INTEGER, status TEXT)');
        DB::statement('CREATE TABLE dealer_feed_runs (id INTEGER PRIMARY KEY, source_id INTEGER, profile TEXT,
            status TEXT, result TEXT, sync_summary TEXT, import_status TEXT, import_unchanged INTEGER,
            created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE services (id INTEGER, user_id INTEGER, title TEXT, city TEXT, status TEXT,
            is_active INTEGER, images TEXT, price_eur REAL, deleted_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE dealer_feed_listings (id INTEGER, service_id INTEGER, source_id INTEGER,
            external_id TEXT, external_key TEXT, import_status TEXT, feed_withdrawn INTEGER DEFAULT 0,
            feed_missing_since TEXT, sync_gallery TEXT, updated_at TEXT)');

        DB::table('users')->insert(['id' => 1, 'user_type' => 'dealer', 'is_active' => true]);
        DB::table('dealer_feed_sources')->insert([
            'id' => 1, 'dealer_id' => 1, 'profile' => 'plus-auto-api',
            'mapping' => json_encode(['id' => 'id', 'status' => 'status'] + array_fill_keys(array_keys(DealerFeedPreview::FIELDS), '')),
        ]);
        $this->source = DealerFeedSource::findOrFail(1);
        foreach (range(1, 4) as $id) {
            DB::table('services')->insert([
                'id' => $id, 'user_id' => 1, 'title' => 'Car '.$id, 'status' => 'active',
                'is_active' => true, 'images' => json_encode(["$id.webp"]),
            ]);
            DB::table('dealer_feed_listings')->insert([
                'id' => $id, 'service_id' => $id, 'source_id' => 1, 'import_status' => 'published',
                'external_id' => (string) $id, 'external_key' => DealerFeedListing::externalKey((string) $id),
            ]);
        }
        // Keep the real parser, planner, database transaction and media cleanup. Skip catalog lookup.
        $this->mock(DealerFeedTrialImport::class)->shouldReceive('prepareListing')->andReturnUsing(
            fn ($source, $row) => [
                'attributes' => ['title' => 'Car '.$row['id'], 'city' => null],
                'photos' => [], 'photo_total' => 0, 'errors' => [], 'warnings' => [],
                'needs_location' => false, 'model_mapping' => null,
            ]
        );
    }

    public static function profiles(): array
    {
        return [
            ['plus-auto-api', 'unavailable', 'active'],
            ['wordpress-1', 'Vândut', 'În stoc'],
            ['wordpress-json', 'inactive', 'available'],
            ['wordpress-universal', 'Indisponibilă', 'Disponibilă'],
        ];
    }

    #[DataProvider('profiles')]
    public function test_withdrawal_and_absence_share_one_timer(string $profile, string $sold, string $active): void
    {
        DB::table('dealer_feed_sources')->update(['profile' => $profile]);
        $this->source->refresh();
        $disk = Storage::disk('public');
        $paths = ['services/1.webp', 'services/thumbnails/card/1.webp'];
        foreach ($paths as $path) {
            $disk->put($path, 'photo');
        }

        $this->sync([1 => $sold, 3 => $active, 4 => $active]);
        foreach ([1, 2] as $id) {
            $listing = DealerFeedListing::findOrFail($id);
            self::assertTrue($listing->awaitingFeedCleanup());
            self::assertFalse($listing->service->is_active);
            self::assertSame(["$id.webp"], $listing->service->images);
        }
        $start = now();
        $this->travelTo($start->copy()->addDays(5)->subSecond());
        $this->sync([2 => $sold, 3 => $active, 4 => $active]);
        foreach ([1, 2] as $id) {
            self::assertTrue(DealerFeedListing::findOrFail($id)->feed_missing_since->equalTo($start));
        }
        $disk->assertExists($paths);

        $this->travelTo($start->copy()->addDays(5));
        $this->sync([1 => $sold, 3 => $active, 4 => $active]);
        foreach ([1, 2] as $id) {
            $listing = DealerFeedListing::findOrFail($id);
            self::assertTrue($listing->service->trashed());
            self::assertSame('expired', $listing->service->status);
            self::assertNull($listing->service->images);
            self::assertNull($listing->feed_missing_since);
            self::assertFalse($listing->feed_withdrawn);
        }
        $disk->assertMissing($paths);
        $this->sync(array_fill(1, 4, $active));
        self::assertSame(2, Service::count());
    }

    #[DataProvider('profiles')]
    public function test_reactivation_preserves_id_and_photos(string $profile, string $sold, string $active): void
    {
        DB::table('dealer_feed_sources')->update(['profile' => $profile]);
        $this->source->refresh();
        $this->sync([1 => $sold, 2 => $active, 3 => $active, 4 => $active]);
        $this->travel(4)->days();
        $this->sync([1 => $sold, 2 => $active, 3 => $active, 4 => $active]);
        self::assertSame(1, DB::table('dealer_feed_runs')->count());
        $this->sync(array_fill(1, 4, $active));
        $listing = DealerFeedListing::findOrFail(1);
        self::assertSame(1, $listing->service->id);
        self::assertFalse($listing->service->trashed());
        self::assertTrue($listing->service->is_active);
        self::assertSame('active', $listing->service->status);
        self::assertSame(['1.webp'], $listing->service->images);
        self::assertFalse($listing->feed_withdrawn);
        self::assertNull($listing->feed_missing_since);
    }

    public function test_mass_drop_cannot_delete_a_previously_withdrawn_car(): void
    {
        $this->sync([1 => 'sold', 2 => 'active', 3 => 'active', 4 => 'active']);
        $this->travel(6)->days();
        $this->sync([1 => 'sold', 2 => 'sold', 4 => 'active']);
        self::assertTrue(DealerFeedListing::findOrFail(1)->awaitingFeedCleanup());
        self::assertSame(3, Service::count());
        self::assertSame(1, DB::table('dealer_feed_runs')->count());
    }

    public function test_manual_activation_resets_the_timer_and_withdrawal_flag(): void
    {
        DB::statement('CREATE TABLE service_deactivation_feedback (service_id INTEGER, is_current INTEGER, updated_at TEXT)');
        $stock = [1 => 'unavailable', 2 => 'active', 3 => 'active', 4 => 'active'];
        $this->sync($stock);
        $this->travel(6)->days();
        $this->actingAs(User::findOrFail(1));
        $request = Request::create('/', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
        app(ServiceController::class)->activate($request, 1);
        $listing = DealerFeedListing::findOrFail(1);
        self::assertTrue($listing->service->is_active);
        self::assertNull($listing->feed_missing_since);
        self::assertFalse($listing->feed_withdrawn);
        $this->sync($stock);
        $listing->refresh();
        self::assertTrue($listing->awaitingFeedCleanup());
        self::assertTrue($listing->feed_missing_since->equalTo(now()));
        self::assertSame(['1.webp'], $listing->service->images);
    }

    public function test_existing_expired_and_manually_deactivated_ads_are_left_alone(): void
    {
        DB::table('services')->where('id', 1)->update(['status' => 'expired', 'is_active' => false]);
        DB::table('dealer_feed_listings')->where('id', 1)->update(['feed_withdrawn' => true]);
        DB::table('services')->where('id', 2)->update(['status' => 'deactivated', 'deleted_at' => now()]);
        $this->sync([1 => 'unavailable', 2 => 'active', 3 => 'active', 4 => 'active']);
        $this->travel(6)->days();
        $this->sync([3 => 'active', 4 => 'active']);
        self::assertSame('expired', Service::findOrFail(1)->status);
        self::assertSame('deactivated', Service::onlyTrashed()->findOrFail(2)->status);
        self::assertSame(0, DealerFeedListing::whereNotNull('feed_missing_since')->count());
        self::assertSame(0, DB::table('dealer_feed_runs')->count());
    }

    public function test_unknown_state_does_not_restore_or_delete_a_withdrawn_listing(): void
    {
        $this->sync([1 => 'unavailable', 2 => 'active', 3 => 'active', 4 => 'active']);
        $this->travel(6)->days();
        $this->sync([1 => 'unclear', 2 => 'active', 3 => 'active', 4 => 'active']);
        self::assertTrue(DealerFeedListing::findOrFail(1)->awaitingFeedCleanup());
        self::assertSame(1, DB::table('dealer_feed_runs')->count());
        $this->sync([1 => 'unavailable', 2 => 'active', 3 => 'active', 4 => 'active']);
        self::assertNull(DealerFeedListing::findOrFail(1)->service->images);
    }

    public function test_missing_id_can_return_in_a_feed_without_a_status_column(): void
    {
        DB::table('dealer_feed_sources')->update(['profile' => 'wordpress-json', 'mapping' => '{"id":"id","status":""}']);
        $this->source->refresh();
        $this->sync([2 => '', 3 => '', 4 => '']);
        self::assertTrue(DealerFeedListing::findOrFail(1)->awaitingFeedCleanup());
        $this->sync(array_fill(1, 4, ''));
        self::assertSame('active', Service::findOrFail(1)->status);
        self::assertNull(DealerFeedListing::findOrFail(1)->feed_missing_since);
    }

    private function sync(array $statuses): void
    {
        $rows = [];
        $xml = '<data>';
        foreach ($statuses as $id => $status) {
            $rows[] = compact('id', 'status');
            $xml .= "<post><id>$id</id><status>$status</status></post>";
        }
        $json = config('dealer-feeds.profiles.'.$this->source->profile.'.format') === 'json';
        app(DealerFeedImport::class)->synchronize($this->source, $json ? json_encode(['items' => $rows]) : $xml.'</data>');
    }
}
