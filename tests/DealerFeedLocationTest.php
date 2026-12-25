<?php

use App\Http\Controllers\Admin\DealerFeedSourceController;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedSource;
use App\Services\DealerFeedCheck;
use App\Services\DealerFeedPreview;
use App\Services\DealerFeedSimulation;
use App\Services\DealerFeedTrialImport;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DealerFeedLocationTest extends TestCase
{
    private DealerFeedSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'feed_test',
            'database.connections.feed_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array',
        ]);
        DB::unprepared("
            CREATE TABLE users (id INTEGER, user_type TEXT, is_active INTEGER, phone TEXT);
            CREATE TABLE dealer_feed_sources (id INTEGER PRIMARY KEY, dealer_id INTEGER, profile TEXT, url TEXT, location_overrides TEXT, updated_at TEXT);
            CREATE TABLE dealer_feed_runs (source_id INTEGER, import_status TEXT);
            CREATE TABLE dealer_feed_listings (id INTEGER, source_id INTEGER, service_id INTEGER, external_id TEXT,
                external_key TEXT, import_status TEXT, sync_gallery TEXT);
            CREATE TABLE dealer_feed_trials (id INTEGER, listing_id INTEGER, status TEXT);
            CREATE TABLE services (id INTEGER, user_id INTEGER, title TEXT, status TEXT, is_active INTEGER, deleted_at TEXT);
            CREATE TABLE categories (id INTEGER, slug TEXT);
            CREATE TABLE car_brands (id INTEGER, name TEXT, slug TEXT);
            CREATE TABLE car_models (id INTEGER, car_brand_id INTEGER, name TEXT, slug TEXT);
            CREATE TABLE counties (id INTEGER, name TEXT, slug TEXT);
            CREATE TABLE localities (id INTEGER, county_id INTEGER, type INTEGER, name TEXT, slug TEXT);
            INSERT INTO users VALUES (1,'dealer',1,'0700000000');
            INSERT INTO categories VALUES (1,'autoturisme');
            INSERT INTO car_brands VALUES (1,'BMW','bmw');
            INSERT INTO car_models VALUES (1,1,'X3','x3');
            INSERT INTO counties VALUES (1,'Buzău','buzau'),(2,'Cluj','cluj');
            INSERT INTO localities VALUES (10,1,9,'Buzău','buzau'),(20,2,9,'Cluj-Napoca','cluj-napoca'),(30,2,3,'Invalid','invalid');
        ");
        DB::table('dealer_feed_sources')->insert([
            'id' => 1, 'dealer_id' => 1, 'profile' => 'wordpress-1', 'url' => 'https://example.test/feed',
            'location_overrides' => json_encode([DealerFeedListing::externalKey('old') => 20]),
        ]);
        $this->source = DealerFeedSource::findOrFail(1);
    }

    private function saveDefault(?int $id, ?string $version = null): void
    {
        $request = Request::create('/', 'PATCH', [
            'default_locality_id' => $id, 'location_version' => $version ?? $this->source->locationVersion(),
        ]);
        app(DealerFeedSourceController::class)->update($request, $this->source, app(DealerFeedCheck::class), app(DealerFeedSimulation::class));
        $this->source->refresh();
    }

    private function city(array $fields = []): ?int
    {
        $entry = $fields + ['id' => 'new', 'brand' => 'BMW', 'model' => 'X3', 'year' => '2020', 'status' => 'active']
            + array_fill_keys(array_keys(DealerFeedPreview::FIELDS), '');
        return app(DealerFeedTrialImport::class)->prepareListing($this->source, $entry)['attributes']['locality_id'];
    }

    public function test_default_is_opt_in_and_does_not_replace_individual_locations(): void
    {
        $before = clone $this->source;
        self::assertNull($this->city());
        $this->saveDefault(10);
        self::assertFalse($this->source->matchesFeedSettings($before));
        self::assertSame(10, $this->city());
        self::assertSame(20, $this->city(['id' => 'old']));
        self::assertSame(20, $this->city(['county' => 'Cluj', 'locality' => 'Cluj-Napoca']));
        self::assertNull($this->city(['county' => 'Cluj']));
        self::assertNull($this->city(['branch_code' => 'unknown']));
        $this->source->profile = 'wordpress-universal';
        self::assertNull($this->city(['locality' => 'unknown']));
        self::assertSame(10, $this->city());
        $this->source->refresh();
        $this->saveDefault(null);
        self::assertNull($this->city());
        self::assertSame(20, $this->city(['id' => 'old']));
    }

    public function test_invalid_stale_and_busy_updates_leave_the_saved_location_intact(): void
    {
        $version = $this->source->locationVersion();
        $this->saveDefault(10);
        $this->saveDefault(30);
        self::assertSame(10, $this->city());
        $this->saveDefault(20, $version);
        self::assertSame(10, $this->city());
        DB::table('dealer_feed_runs')->insert(['source_id' => 1, 'import_status' => 'queued']);
        $this->saveDefault(20);
        self::assertSame(10, $this->city());
    }

    public function test_xml_comparison_resolves_twelve_new_ids_without_overriding_the_existing_stock(): void
    {
        $xml = '<data>';
        $choices = [];
        for ($i = 1; $i <= 87; $i++) {
            $key = DealerFeedListing::externalKey((string) $i);
            if ($i <= 75) {
                $choices[$key] = $i === 1 ? 20 : 10;
                DB::table('services')->insert(['id' => $i, 'user_id' => 1, 'title' => 'BMW', 'status' => 'active', 'is_active' => true]);
                DB::table('dealer_feed_listings')->insert([
                    'id' => $i, 'source_id' => 1, 'service_id' => $i, 'import_status' => 'published',
                    'external_id' => $i, 'external_key' => $key,
                ]);
            }
            if ($i <= 65 || $i > 75) {
                $xml .= "<post><id>$i</id><brand>BMW</brand><model>X3</model><year>2020</year></post>";
            }
        }
        $this->source->forceFill(['location_overrides' => $choices])->save();
        $simulate = function () use ($xml) {
            $this->source->mapping = ['id' => 'id', 'brand' => 'brand', 'model' => 'model', 'year' => 'year']
                + array_fill_keys(array_keys(DealerFeedPreview::FIELDS), '');
            return app(DealerFeedSimulation::class)->run($this->source, includePlan: true, downloaded: $xml.'</data>');
        };
        $before = $simulate();
        self::assertSame(77, $before['total']);
        self::assertSame(12, $before['blocked']);
        self::assertNull($before['blocking_error']);
        self::assertSame(10, $before['change_counts']['missing']);
        $this->saveDefault(10);
        $after = $simulate();
        self::assertSame(0, $after['blocked']);
        self::assertSame(12, $after['change_counts']['new']);
        self::assertSame(10, $after['change_counts']['missing']);
        self::assertSame(20, $after['locations'][DealerFeedListing::externalKey('1')]['locality_id']);
        self::assertSame(10, $after['locations'][DealerFeedListing::externalKey('87')]['locality_id']);
        self::assertNotSame($before['fingerprint'], $after['fingerprint']);
    }
}
