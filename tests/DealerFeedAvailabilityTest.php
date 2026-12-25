<?php

use App\Http\Controllers\Admin\DealerFeedSourceController;
use App\Http\Controllers\ServiceController;
use App\Jobs\DownloadDealerFeedPhotos;
use App\Jobs\SyncDealerFeed;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedSource;
use App\Models\Service;
use App\Models\User;
use App\Services\DealerFeedDownload;
use App\Services\DealerFeedException;
use App\Services\DealerFeedImport;
use App\Services\DealerFeedPreview;
use App\Services\DealerFeedQueuePriority;
use App\Services\DealerFeedSimulation;
use App\Services\DealerFeedTrialImport;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

final class DealerFeedAvailabilityTest extends TestCase
{
    private DealerFeedSource $source;
    private array $invalidIds = [];
    private array $photos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config([
            'database.default' => 'feed_test',
            'database.connections.feed_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Storage::fake('public');
        DB::statement('CREATE TABLE users (id INTEGER, user_type TEXT, is_active INTEGER, name TEXT, company_name TEXT)');
        DB::statement('CREATE TABLE dealer_feed_sources (id INTEGER, dealer_id INTEGER, profile TEXT, mapping TEXT, name TEXT, last_check TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE dealer_feed_trials (id INTEGER, listing_id INTEGER, status TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE dealer_feed_runs (id INTEGER PRIMARY KEY, source_id INTEGER, profile TEXT,
            status TEXT, result TEXT, sync_summary TEXT, import_status TEXT, import_unchanged INTEGER, snapshot_path TEXT,
            created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE services (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT, city TEXT, status TEXT,
            slug TEXT, published_at TEXT, created_at TEXT, is_active INTEGER, images TEXT, price_eur REAL, deleted_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE dealer_feed_listings (id INTEGER PRIMARY KEY, service_id INTEGER, source_id INTEGER,
            external_id TEXT, external_key TEXT, import_status TEXT, feed_withdrawn INTEGER DEFAULT 0,
            import_run_id INTEGER, import_error TEXT, photo_fingerprint TEXT, created_at TEXT,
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
                'attributes' => ['title' => 'Car '.$row['id'], 'city' => null, 'user_id' => 1],
                'photos' => $this->photos[$row['id']] ?? [], 'photo_total' => count($this->photos[$row['id']] ?? []), 'warnings' => [],
                'errors' => in_array($row['id'], $this->invalidIds, true) ? ['Alege județul și localitatea.'] : [],
                'only_listing_errors' => in_array($row['id'], $this->invalidIds, true),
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

    #[DataProvider('profiles')]
    public function test_partial_sync_applies_valid_rows_and_defers_removals(string $profile, string $sold, string $active): void
    {
        DB::table('dealer_feed_sources')->update(['profile' => $profile]);
        $this->source->refresh();
        DB::table('services')->whereIn('id', [1, 2])->update(['title' => 'Previous']);
        $this->invalidIds = ['2', '6'];
        $stock = [1 => $active, 2 => $active, 3 => $sold, 5 => $active, 6 => $active];
        $result = $this->sync($stock);
        self::assertSame('partial', $result['state']);
        self::assertSame(2, $result['blocked']);
        self::assertSame(2, $result['counts']['deferred']);
        self::assertSame(1, $result['counts']['missing']);
        self::assertSame(1, $result['counts']['new']);
        self::assertSame(1, $result['counts']['updated']);
        self::assertSame('Car 1', Service::findOrFail(1)->title);
        self::assertSame('Previous', Service::findOrFail(2)->title);
        self::assertSame(5, Service::count());
        self::assertSame(0, DealerFeedListing::whereNotNull('feed_missing_since')->count());
        self::assertSame('partial', $this->sync($stock)['state']);
        self::assertSame(1, DB::table('dealer_feed_runs')->count());

        $this->invalidIds = [];
        self::assertSame('applied', $this->sync($stock)['state']);
        self::assertSame('Car 2', Service::findOrFail(2)->title);
        self::assertSame(2, DealerFeedListing::whereNotNull('feed_missing_since')->count());
        self::assertSame(6, DealerFeedListing::count());
    }

    public function test_a_partial_feed_cannot_remove_photos_or_bypass_the_mass_drop_guard(): void
    {
        $this->sync([2 => 'active', 3 => 'active', 4 => 'active']);
        $this->travel(6)->days();
        DB::table('services')->where('id', 3)->update(['title' => 'Before']);
        $this->invalidIds = ['2', '7'];
        self::assertSame('blocked', $this->sync([3 => 'active', 7 => 'active', 2 => 'sold'])['state']);
        self::assertSame('Before', Service::findOrFail(3)->title);
        self::assertSame('partial', $this->sync([2 => 'active', 3 => 'active', 4 => 'active'])['state']);
        self::assertSame(['1.webp'], Service::withTrashed()->findOrFail(1)->images);
        self::assertTrue(DealerFeedListing::findOrFail(1)->awaitingFeedCleanup());
    }

    public function test_only_valid_galleries_are_queued_and_live_photos_stay_in_place(): void
    {
        Bus::fake();
        $this->invalidIds = ['2'];
        $this->photos = array_fill_keys([1, 2, 5], ['https://example.test/new.webp']);
        DB::table('dealer_feed_listings')->update(['photo_fingerprint' => 'old']);
        $result = $this->sync(array_fill(1, 5, 'active'));
        self::assertSame('partial', $result['state']);
        self::assertSame(1, $result['counts']['galleries']);
        Bus::assertDispatchedTimes(DownloadDealerFeedPhotos::class, 2);
        Bus::assertDispatched(DownloadDealerFeedPhotos::class, fn ($job) => $job->listingId === 1 && $job->updatesGallery);
        Bus::assertDispatched(DownloadDealerFeedPhotos::class, fn ($job) => $job->listingId === 5 && ! $job->updatesGallery);
        self::assertSame(['1.webp'], Service::findOrFail(1)->images);
        self::assertSame(['2.webp'], Service::findOrFail(2)->images);
        self::assertNull(DealerFeedListing::findOrFail(2)->sync_gallery);
        self::assertSame('waiting', DealerFeedListing::findOrFail(5)->import_status);
        self::assertSame('skipped', $this->sync(array_fill(1, 5, 'active'))['state']);
    }

    public function test_missing_duplicate_ids_and_wrong_owners_still_stop_the_whole_transaction(): void
    {
        DB::table('services')->where('id', 1)->update(['title' => 'Before']);
        $rows = array_map(fn ($id) => ['id' => (string) $id, 'status' => 'active'], range(1, 4));
        foreach (['', '2'] as $badId) {
            $snapshot = json_encode(['items' => [...$rows, ['id' => $badId, 'status' => 'active']]]);
            $result = app(DealerFeedImport::class)->synchronize($this->source, $snapshot);
            self::assertSame('blocked', $result['state']);
        }
        DB::table('services')->where('id', 2)->update(['user_id' => 99]);
        self::assertSame('blocked', $this->sync(array_fill(1, 4, 'active'))['state']);
        self::assertSame('Before', Service::findOrFail(1)->title);
        self::assertSame(0, DB::table('dealer_feed_runs')->count());
    }

    private function migrateStatus(): void
    {
        $migration = require database_path('migrations/2026_12_25_090000_add_last_automatic_sync_to_dealer_feed_sources.php');
        $migration->up();
        self::assertNull($this->source->refresh()->last_automatic_sync);
    }

    public function test_admin_shows_last_automatic_check_and_default_city_separately_from_manual_history(): void
    {
        $this->migrateStatus();
        $this->withoutVite();
        view()->share('errors', new Illuminate\Support\ViewErrorBag);
        DB::unprepared("
            CREATE TABLE dealer_feed_mapping_notices (id INTEGER, resolved_at TEXT, last_seen_at TEXT);
            CREATE TABLE counties (id INTEGER, name TEXT);
            CREATE TABLE localities (id INTEGER, name TEXT, type INTEGER, county_id INTEGER);
            INSERT INTO counties VALUES (1, 'Buzău');
            INSERT INTO localities VALUES (10, 'Buzău', 9, 1);
            ALTER TABLE dealer_feed_sources ADD COLUMN location_overrides TEXT;
            ALTER TABLE dealer_feed_sources ADD COLUMN last_checked_at TEXT;
        ");
        $this->source->forceFill([
            'last_automatic_sync' => ['state' => 'blocked', 'at' => now()->toIso8601String(), 'reason' => 'ID duplicat.'],
            'last_checked_at' => now()->subDay(),
            'location_overrides' => ['default' => 10],
        ])->save();
        $controller = app(DealerFeedSourceController::class);
        $index = $controller->index()->render();
        self::assertStringContainsString('Sincronizare blocată', $index);
        self::assertStringContainsString('ID duplicat.', $index);
        self::assertStringNotContainsString('Sursa nu intră în programul automat', $index);
        $form = $controller->edit(request(), $this->source, app(DealerFeedSimulation::class))->getContent();
        self::assertStringContainsString('Ultima verificare automată', $form);
        self::assertStringContainsString('Ultima verificare manuală', $form);
        self::assertStringContainsString('value="10" selected>Buzău', $form);
        DB::table('users')->update(['is_active' => false]);
        self::assertStringContainsString('Sursa nu intră în programul automat', $controller->index()->render());
    }

    public function test_worker_reports_no_changes_blockages_and_partial_sync_without_replacing_manual_preview(): void
    {
        $this->migrateStatus();
        $this->source->forceFill(['last_check' => ['run_id' => 91]])->save();
        $settingsDate = $this->source->updated_at;
        $snapshot = $this->snapshot(array_fill(1, 4, 'active'));
        $download = $this->mock(DealerFeedDownload::class);
        $download->shouldReceive('fetchSource')->times(4)->andReturn($snapshot, $snapshot, $snapshot, '{"items":[]}');
        $priority = $this->mock(DealerFeedQueuePriority::class);
        $priority->shouldReceive('userWorkPending')->andReturn(false);
        $check = function () use ($download, $priority) {
            $this->travel(12)->hours();
            (new SyncDealerFeed(1))->handle($download, app(DealerFeedImport::class), $priority);
            return $this->source->refresh()->last_automatic_sync;
        };
        $first = $check();
        self::assertSame('unchanged', $first['state']);
        self::assertSame(4, $first['counts']['unchanged']);
        self::assertSame(0, DB::table('dealer_feed_runs')->count());
        $this->invalidIds = ['1'];
        DB::table('services')->where('id', 3)->update(['title' => 'Before']);
        $partial = $check();
        self::assertSame('partial', $partial['state']);
        self::assertNotSame($first['at'], $partial['at']);
        self::assertSame(1, $partial['blocked']);
        self::assertSame(1, $partial['counts']['updated']);
        $html = view('admin.dealer-feeds.automatic-status', ['source' => $this->source, 'eligible' => true])->render();
        self::assertStringContainsString('Sincronizare parțială', $html);
        self::assertStringContainsString('Alege județul și localitatea.', $html);
        $this->invalidIds = ['1', '2', '3', '4'];
        self::assertSame('blocked', $check()['state']);
        self::assertSame('blocked', $check()['state']);
        self::assertSame(1, DB::table('dealer_feed_runs')->count());
        self::assertSame(['run_id' => 91], $this->source->last_check);
        self::assertTrue($settingsDate->equalTo($this->source->updated_at));
    }

    public function test_queue_priority_and_failed_download_do_not_change_stock_or_expose_urls(): void
    {
        $this->migrateStatus();
        $job = (new SyncDealerFeed(1))->withFakeQueueInteractions();
        $download = $this->mock(DealerFeedDownload::class);
        $download->shouldReceive('fetchSource')->once()->andThrow(new DealerFeedException('Invalid https://example.test/?token=PRIVATE'));
        $priority = $this->mock(DealerFeedQueuePriority::class);
        $priority->shouldReceive('userWorkPending')->andReturn(true, false);
        $job->handle($download, app(DealerFeedImport::class), $priority);
        $job->assertReleased(300);
        self::assertSame('deferred', $this->source->refresh()->last_automatic_sync['state']);
        $job->handle($download, app(DealerFeedImport::class), $priority);
        self::assertSame('blocked', $this->source->refresh()->last_automatic_sync['state']);
        self::assertStringNotContainsString('PRIVATE', $this->source->last_automatic_sync['reason']);
        $this->travel(12)->hours();
        $job->handle($download, app(DealerFeedImport::class), $priority);
        self::assertSame('skipped', $this->source->refresh()->last_automatic_sync['state']);
        self::assertSame(4, Service::count());
        self::assertSame(0, DB::table('dealer_feed_runs')->count());
    }

    public function test_manual_confirmation_stays_strict_for_invalid_rows(): void
    {
        $this->invalidIds = ['2'];
        Storage::fake('local')->put('preview.json', $this->snapshot(array_fill(1, 4, 'active')));
        $this->source->forceFill(['last_check' => ['run_id' => 91]])->save();
        DB::table('dealer_feed_runs')->insert(['id' => 91, 'source_id' => 1, 'profile' => 'plus-auto-api',
            'status' => 'verified', 'snapshot_path' => 'preview.json']);
        $report = app(DealerFeedSimulation::class)->run($this->source);
        self::assertSame(1, $report['blocked']);
        $this->expectException(DealerFeedException::class);
        $this->expectExceptionMessage('blocaje');
        app(DealerFeedImport::class)->queue($this->source, 91, $report['fingerprint']);
    }

    public function test_status_write_failure_does_not_retry_an_already_committed_sync(): void
    {
        $this->migrateStatus();
        DB::statement("CREATE TRIGGER reject_status BEFORE UPDATE OF last_automatic_sync ON dealer_feed_sources
            BEGIN SELECT RAISE(FAIL, 'status unavailable'); END");
        Illuminate\Support\Facades\Exceptions::fake();
        DB::table('services')->where('id', 1)->update(['title' => 'Before']);
        $download = $this->mock(DealerFeedDownload::class);
        $download->shouldReceive('fetchSource')->once()->andReturn($this->snapshot(array_fill(1, 4, 'active')));
        $priority = $this->mock(DealerFeedQueuePriority::class);
        $priority->shouldReceive('userWorkPending')->andReturn(false);
        $job = (new SyncDealerFeed(1))->withFakeQueueInteractions();
        $job->handle($download, app(DealerFeedImport::class), $priority);
        $job->assertNotReleased();
        Illuminate\Support\Facades\Exceptions::assertReported(Illuminate\Database\QueryException::class);
        self::assertSame('Car 1', Service::findOrFail(1)->title);
        self::assertSame(1, DB::table('dealer_feed_runs')->count());
    }

    private function sync(array $statuses): array
    {
        return app(DealerFeedImport::class)->synchronize($this->source, $this->snapshot($statuses));
    }

    private function snapshot(array $statuses): string
    {
        $rows = [];
        $xml = '<data>';
        foreach ($statuses as $id => $status) {
            $rows[] = compact('id', 'status');
            $xml .= "<post><id>$id</id><status>$status</status></post>";
        }
        $json = config('dealer-feeds.profiles.'.$this->source->profile.'.format') === 'json';
        return $json ? json_encode(['items' => $rows]) : $xml.'</data>';
    }
}
