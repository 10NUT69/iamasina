<?php

use App\Http\Middleware\TrackVisit;
use App\Jobs\ApplyServiceGalleryEdit;
use App\Jobs\ProcessServiceImages;
use App\Models\Service;
use App\Models\User;
use App\Support\ServiceImageStorage;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

final class ManualListingGalleryTest extends TestCase
{
    private const LISTING = [
        'title' => 'Test', 'description' => 'Test', 'category_id' => 1, 'county_id' => 1,
        'locality_id' => 1, 'phone' => 'test', 'price_type' => 'fixed', 'currency' => 'EUR',
        'brand_id' => 1, 'model_id' => 1, 'an_fabricatie' => 2012,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'testing');
        $this->withoutMiddleware(TrackVisit::class);
        config([
            'database.default' => 'gallery_test',
            'database.connections.gallery_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array', 'filesystems.default' => 'local',
        ]);
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        Notification::fake();
        Log::spy();
        $this->actingAs((new User)->forceFill(['id' => 1, 'is_active' => true]));
        // Staging and final save must share the same browser session.
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());

        foreach (['categories', 'counties', 'car_brands', 'car_models'] as $table) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, slug TEXT)");
            DB::table($table)->insert(['id' => 1, 'slug' => 'autoturisme']);
        }
        DB::statement('CREATE TABLE localities (id INTEGER PRIMARY KEY, name TEXT, latitude REAL,
            longitude REAL, county_id INTEGER, type INTEGER)');
        DB::table('localities')->insert(['id' => 1, 'county_id' => 1, 'type' => 9, 'name' => 'Test']);
        DB::statement('CREATE TABLE services (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT,
            description TEXT, category_id INTEGER, county_id INTEGER, locality_id INTEGER, city TEXT,
            phone TEXT, email TEXT, price_value REAL, price_type TEXT, currency TEXT, price_eur REAL,
            brand_id INTEGER, model_id INTEGER, car_generation_id INTEGER, an_fabricatie INTEGER, km INTEGER,
            vin TEXT, putere INTEGER, capacitate_cilindrica INTEGER, combustibil_id INTEGER, cutie_viteze_id INTEGER,
            caroserie_id INTEGER, culoare_id INTEGER, tractiune_id INTEGER, norma_poluare_id INTEGER,
            numar_usi INTEGER, numar_locuri INTEGER, culoare_opt_id INTEGER, slug TEXT, status TEXT,
            is_active INTEGER DEFAULT 1, published_at TEXT, images TEXT, created_at TEXT, updated_at TEXT,
            deleted_at TEXT, '.implode(' INTEGER, ', array_keys(Service::FEATURE_OPTIONS)).' INTEGER)');
    }

    public function test_optional_account_receives_verification_and_publication_is_immediate(): void
    {
        auth()->logout();
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT,
            email_verified_at DATETIME, user_type TEXT, is_active INTEGER DEFAULT 1, company_name TEXT,
            cui TEXT, phone TEXT, county TEXT, city TEXT, address TEXT, created_at DATETIME, updated_at DATETIME)');
        (require database_path('migrations/2026_05_30_080000_create_email_notification_logs_table.php'))->up();
        (require database_path('migrations/2026_12_23_161000_schedule_account_emails.php'))->up();
        $this->post(route('services.store'), self::LISTING + [
            'email' => 'new@example.org', 'password' => 'test-password',
        ])->assertSessionHas('success', fn ($message) => str_contains($message, 'Verifică emailul')
            && str_contains($message, 'Poți adăuga fotografii'));
        $user = User::firstOrFail();
        $this->artisan('emails:send-pending')->assertSuccessful();
        Notification::assertSentToTimes($user, \Illuminate\Auth\Notifications\VerifyEmail::class, 1);
        Notification::assertNotSentTo($user, \App\Notifications\ServicePublishedConfirmation::class);
        $this->assertDatabaseHas('email_notification_logs', [
            'user_id' => $user->id, 'notification_type' => 'service_published',
            'status' => 'waiting_verification', 'service_count' => 1,
        ]);
        self::assertSame('active', Service::firstOrFail()->status);
    }

    public function test_guest_without_account_gets_no_email_or_account_instructions(): void
    {
        auth()->logout();
        DB::statement('ALTER TABLE services ADD COLUMN contact_name TEXT');
        $this->post(route('services.store'), self::LISTING + ['email' => 'guest@example.org'])
            ->assertSessionHas('success', 'Anunțul tău a fost publicat cu succes!');
        Notification::assertNothingSent();
    }

    public function test_empty_gallery_is_optional_and_only_bounded_diagnostics_are_logged(): void
    {
        $this->post(route('services.store'), self::LISTING)->assertSessionHas('success');
        Log::shouldNotHaveReceived('info');
        $this->post(route('services.store'), self::LISTING + ['photo_report' => [
            'format' => '2', 'oversize' => '1', 'confirmed_empty' => '1', 'name' => 'private.jpg',
            'capacity' => '-1', 'failed' => '10000', 'missing' => ['invalid'],
        ]])->assertSessionHas('success');

        self::assertSame([[], []], Service::orderBy('id')->get()->pluck('images')->all());
        Queue::assertNothingPushed();
        Log::shouldHaveReceived('info')->once()->with('Manual listing gallery report', [
            'service_id' => 2, 'action' => 'create', 'submitted_photos' => 0, 'confirmed_empty' => true,
            'browser_counts' => ['oversize' => 1, 'format' => 2],
        ]);
    }

    public function test_missing_id_blocks_creation_and_valid_ids_keep_their_cover_after_retry(): void
    {
        $url = route('services.store');
        $ids = [];
        foreach ([11, 22] as $width) {
            $ids[] = $this->postJson($url, ['upload_temporary' => '1',
                'image' => UploadedFile::fake()->image('test.jpg', $width, 12)])->assertCreated()->json('id');
        }
        $this->post($url, self::LISTING + ['temporary_image_ids' => [$ids[0], str_repeat('a', 64)]])
            ->assertSessionHasErrors('temporary_image_ids');
        self::assertSame(0, Service::count());
        Queue::assertNothingPushed();
        $this->post($url, self::LISTING + ['temporary_image_ids' => $ids, 'primary_image_index' => 1,
            'photo_report' => ['missing' => '1', 'confirmed_empty' => '1']])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'în curs de procesare'));
        Queue::assertPushed(ProcessServiceImages::class, fn ($job) => count($job->pendingImages) === 2
            && str_ends_with($job->pendingImages[0], $ids[1]) && str_ends_with($job->pendingImages[1], $ids[0]));
        Log::shouldHaveReceived('info')->once()->with('Manual listing gallery report', [
            'service_id' => 1, 'action' => 'create', 'submitted_photos' => 2, 'confirmed_empty' => false,
            'browser_counts' => ['missing' => 1],
        ]);
    }

    public function test_edit_keeps_published_gallery_until_the_new_batch_is_processed(): void
    {
        $this->post(route('services.store'), self::LISTING)->assertSessionHas('success');
        $service = Service::firstOrFail();
        $service->images = ['existing.webp'];
        $service->save();
        $url = route('services.update', $service->id);
        $id = $this->putJson($url, ['upload_temporary' => '1',
            'image' => UploadedFile::fake()->image('test.jpg')])->assertCreated()->json('id');
        $this->put($url, self::LISTING + [
            'gallery_revision' => ServiceImageStorage::galleryRevision($service->images),
            'gallery_order' => ['new:'.$id, 'existing:0'], 'photo_report' => ['format' => '1'],
        ])->assertSessionHas('success');
        self::assertSame(['existing.webp'], $service->refresh()->images);
        Queue::assertPushed(ApplyServiceGalleryEdit::class, fn ($job) => count($job->pendingImages) === 1
            && $job->order === [['new' => 0], ['existing' => 0]]);
        Log::shouldHaveReceived('info')->once()->with('Manual listing gallery report', [
            'service_id' => 1, 'action' => 'edit', 'submitted_photos' => 2, 'confirmed_empty' => false,
            'browser_counts' => ['format' => 1],
        ]);
    }
}
