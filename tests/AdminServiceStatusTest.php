<?php

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class AdminServiceStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'testing');
        $this->withoutVite();
        $this->freezeSecond();
        config([
            'database.default' => 'listing_test',
            'database.connections.listing_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        Storage::fake('public');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, user_type TEXT,
            is_active INTEGER DEFAULT 1, is_admin INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, sort_order INTEGER)');
        DB::statement('CREATE TABLE messages (id INTEGER, conversation_id INTEGER, sender_id INTEGER, read_at TEXT)');
        DB::statement('CREATE TABLE conversations (id INTEGER, buyer_id INTEGER, seller_id INTEGER,
            buyer_deleted_at TEXT, seller_deleted_at TEXT)');
        DB::statement('CREATE TABLE services (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT, description TEXT,
            category_id INTEGER, status TEXT, is_active INTEGER, images TEXT, price_value REAL, price_type TEXT,
            price_eur REAL, currency TEXT, phone TEXT, email TEXT, created_at TEXT, published_at TEXT,
            updated_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE dealer_feed_listings (service_id INTEGER, feed_missing_since TEXT,
            feed_withdrawn INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE service_deactivation_feedback (id INTEGER PRIMARY KEY, service_id INTEGER,
            user_id INTEGER, answer TEXT, sold_on TEXT, completion_status TEXT, survey_version TEXT,
            deactivated_at TEXT, title TEXT, brand_id INTEGER, model_id INTEGER, brand_name TEXT, model_name TEXT,
            an_fabricatie INTEGER, km INTEGER, price_value REAL, currency TEXT, price_eur REAL, category_id INTEGER,
            county_id INTEGER, locality_id INTEGER, county_name TEXT, locality_name TEXT, seller_type TEXT,
            service_created_at TEXT, service_published_at TEXT, days_to_deactivate INTEGER, is_current INTEGER,
            excluded_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('categories')->insert(['id' => 1, 'name' => 'Auto', 'slug' => 'autoturisme']);
        foreach ([1, 2] as $id) {
            DB::table('users')->insert(['id' => $id, 'name' => 'User '.$id, 'email' => "$id@example.test",
                'is_admin' => $id === 1, 'user_type' => 'individual', 'created_at' => now()]);
        }
        foreach ([1 => 'active', 2 => 'active', 3 => 'deactivated', 4 => 'expired', 5 => 'pending', 6 => 'active'] as $id => $state) {
            DB::table('services')->insert([
                'id' => $id, 'user_id' => 2, 'title' => 'Listing-'.$id, 'category_id' => 1,
                'status' => $state, 'is_active' => $state === 'active',
                'images' => in_array($id, [2, 4, 6]) ? null : '["one.webp","two.webp"]',
                'created_at' => now()->subDays(10), 'published_at' => now()->subDays(10),
                'deleted_at' => in_array($id, [3, 4, 6]) ? now()->subDay() : null,
            ]);
        }
        $this->actingAs(User::findOrFail(1));
    }

    public function test_admin_and_owner_write_the_same_listing_state_without_admin_survey(): void
    {
        $url = route('admin.services.toggle', 1);
        $disk = Storage::disk('public');
        $disk->put('services/one.webp', 'photo');
        $this->post($url, ['target_status' => 'deactivated'])->assertSessionHas('success');
        $adminState = Service::withTrashed()->findOrFail(1);
        self::assertTrue($adminState->isDeactivated());
        self::assertTrue($adminState->is_active);
        self::assertSame(['one.webp', 'two.webp'], $adminState->images);
        self::assertSame(0, DB::table('service_deactivation_feedback')->count());
        $this->post($url, ['target_status' => 'deactivated'])->assertSessionHas('error');
        $this->actingAs(User::findOrFail(2));
        $this->postJson(route('services.activate', 1))->assertOk();
        $this->postJson(route('services.deactivate', 1), ['completion_status' => 'completed', 'answer' => 'sold', 'sold_on' => 'iaauto'])->assertOk();
        self::assertSame($adminState->getAttributes(), Service::withTrashed()->findOrFail(1)->getAttributes());
        $this->post($url)->assertNotFound();
        $this->actingAs(User::findOrFail(1));
        $this->post($url, ['target_status' => 'active'])->assertSessionHas('success');
        self::assertSame('active', Service::findOrFail(1)->status);
        self::assertSame(0, DB::table('service_deactivation_feedback')->value('is_current'));
        self::assertSame('sold', DB::table('service_deactivation_feedback')->value('answer'));
        $disk->assertExists('services/one.webp');
    }

    public function test_account_separates_active_deactivated_and_other_inactive_listings(): void
    {
        $this->withoutExceptionHandling();
        $this->post(route('admin.services.toggle', 1), ['target_status' => 'deactivated'])->assertSessionHas('success');
        foreach ([7 => 'active', 8 => 'expired', 9 => 'rejected', 10 => 'pending', 11 => 'active'] as $id => $state) {
            DB::table('services')->insert([
                'id' => $id, 'user_id' => $id >= 10 ? 1 : 2, 'title' => 'Listing-'.$id, 'category_id' => 1,
                'status' => $state, 'is_active' => $id !== 7, 'created_at' => now(),
            ]);
        }
        $this->actingAs(User::findOrFail(2));
        $active = $this->get(route('account.index', ['tab' => 'anunturi']))->assertOk()
            ->assertSee('id="service-2"', false)->assertSee('data-url="'.route('services.renew', 2).'"', false);
        $inactive = $this->get(route('account.index', ['tab' => 'dezactivate']))->assertOk()
            ->assertSee('Dezactivat')->assertSee('În așteptare')->assertSee('Inactiv')->assertSee('Expirat')->assertSee('Respins')
            ->assertSee(route('services.activate', 1))->assertSee(route('services.activate', 3))
            ->assertDontSee('onclick="refreshService(this)"', false);
        foreach ([1, 3, 5, 7, 8, 9] as $id) {
            $active->assertDontSee('id="service-'.$id.'"', false);
            $inactive->assertSee('id="service-'.$id.'"', false);
        }
        foreach ([4, 6, 10, 11] as $id) {
            $active->assertDontSee('id="service-'.$id.'"', false);
            $inactive->assertDontSee('id="service-'.$id.'"', false);
        }
        $inactive->assertDontSee('id="service-2"', false);
        foreach ([5, 7, 8, 9] as $id) {
            $inactive->assertDontSee(route('services.activate', $id))->assertSee(route('services.edit', $id));
        }

        $this->actingAs(User::findOrFail(1));
        $this->post(route('admin.services.toggle', 1), ['target_status' => 'active'])->assertSessionHas('success');
        $this->actingAs(User::findOrFail(2));
        $this->get(route('account.index', ['tab' => 'anunturi']))->assertOk()->assertSee('id="service-1"', false);
        $this->get(route('account.index', ['tab' => 'dezactivate']))->assertOk()->assertDontSee('id="service-1"', false);
    }

    public function test_renew_only_changes_the_date_of_an_active_owned_listing(): void
    {
        $this->postJson(route('services.renew', 1))->assertNotFound();
        $this->post(route('admin.services.toggle', 2), ['target_status' => 'deactivated'])->assertSessionHas('success');
        $this->actingAs(User::findOrFail(2));
        $expected = Service::findOrFail(1)->getAttributes();
        $expected['created_at'] = now()->toDateTimeString();
        $this->postJson(route('services.renew', 1))->assertOk();
        self::assertSame($expected, Service::findOrFail(1)->getAttributes());
        DB::table('services')->where('id', 1)->update(['is_active' => false, 'created_at' => now()->subDay()]);
        $snapshot = fn () => DB::table('services')->orderBy('id')->get()->toJson();
        $before = $snapshot();
        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            $this->postJson(route('services.renew', $id))->assertNotFound();
        }
        self::assertSame($before, $snapshot());
    }

    public function test_bulk_skips_trash_and_resets_feed_timer_only_on_reactivation(): void
    {
        DB::table('dealer_feed_listings')->insert(['service_id' => 3, 'feed_missing_since' => now()->subDay(), 'feed_withdrawn' => 1]);
        $url = route('admin.services.bulk');
        $untouched = fn () => DB::table('services')->whereIn('id', [4, 5, 6])->orderBy('id')->get()->toJson();
        $original = $untouched();
        $this->post($url, ['action' => 'deactivate', 'ids' => '1,2,2,3,4,5,6'])->assertSessionHas('success');
        self::assertSame([], Service::onlyTrashed()->findOrFail(2)->images);
        self::assertTrue(Service::onlyTrashed()->findOrFail(1)->isDeactivated());
        self::assertNotNull(DB::table('dealer_feed_listings')->value('feed_missing_since'));
        $this->post($url, ['action' => 'activate', 'ids' => '1,2,3,4,6'])->assertSessionHas('success');
        foreach ([1, 2, 3] as $id) {
            $ad = Service::findOrFail($id);
            self::assertTrue($ad->is_active);
            self::assertSame('active', $ad->status);
            self::assertTrue($ad->published_at->equalTo(now()->subDays(10)));
        }
        self::assertNull(DB::table('dealer_feed_listings')->value('feed_missing_since'));
        self::assertSame(0, DB::table('dealer_feed_listings')->value('feed_withdrawn'));
        self::assertSame($original, $untouched());
        self::assertSame(0, DB::table('service_deactivation_feedback')->count());
    }

    public function test_edit_keeps_state_unless_explicitly_changed_and_rejects_stale_forms(): void
    {
        $url = route('admin.services.update', 1);
        $fields = ['title' => 'Updated', 'description' => 'Description', 'category_id' => 1,
            'price_type' => 'fixed', 'currency' => 'EUR', 'price_value' => 4200];
        $this->put($url, $fields + ['status' => 'deactivated'])->assertSessionHas('success');
        $listing = Service::onlyTrashed()->findOrFail(1);
        self::assertTrue($listing->isDeactivated());
        self::assertSame('Updated', $listing->title);
        $this->put($url, $fields + ['original_status' => 'active', 'status' => 'active'])->assertSessionHasErrors('status');
        $this->travel(2)->days();
        $this->put($url, $fields + ['status' => 'deactivated'])->assertSessionHas('success');
        self::assertTrue($listing->deleted_at->equalTo($listing->fresh()->deleted_at));
        $this->put($url, $fields + ['status' => 'active'])->assertSessionHas('success');
        self::assertSame('active', Service::findOrFail(1)->status);
        $this->put(route('admin.services.update', 4), $fields + ['status' => 'active'])->assertSessionHasErrors('status');
        self::assertSame('expired', Service::onlyTrashed()->findOrFail(4)->status);
    }

    public function test_admin_views_separate_trash_and_support_both_toggle_locations(): void
    {
        $this->withoutExceptionHandling();
        $this->get(route('admin.services.index', ['status' => 'deactivated']))->assertOk()
            ->assertSee('Listing-3')->assertDontSee('Listing-4')->assertDontSee('Listing-6')
            ->assertSee('formaction="'.route('admin.services.toggle', 3).'"', false)->assertSee('Reactivează')
            ->assertSee('onclick="deleteSoft(3)"', false);
        $this->get(route('admin.services.index', ['status' => 'trashed']))->assertOk()
            ->assertSee('Listing-4')->assertSee('Listing-6')->assertDontSee('Listing-3')->assertDontSee('name="target_status"', false)
            ->assertDontSee('onclick="deleteSoft(', false);
        $this->get(route('admin.services.edit', 3))->assertOk()->assertSee('value="deactivated" selected', false);
        $this->get(route('admin.users.index'))->assertOk()->assertSee('DEZACTIVAT')
            ->assertSee('formaction="'.route('admin.services.toggle', 3).'"', false)
            ->assertSee('onclick="softDeleteAdminService(3)"', false)
            ->assertDontSee('onclick="softDeleteAdminService(4)"', false)
            ->assertDontSee('formaction="'.route('admin.services.toggle', 4).'"', false);
    }

    public function test_trash_cannot_be_restored_or_permanently_deleted_by_a_stale_action(): void
    {
        $this->post(route('admin.services.toggle', 4))->assertSessionHas('error');
        $this->delete(route('admin.services.destroy', 4))->assertSessionHas('error');
        self::assertSame('expired', Service::onlyTrashed()->findOrFail(4)->status);
        $this->post(route('admin.services.toggle', 5))->assertSessionHas('success');
        self::assertSame('active', Service::findOrFail(5)->status);
    }

    public function test_deactivated_listing_can_go_directly_to_trash_without_losing_its_row(): void
    {
        $disk = Storage::disk('public');
        $paths = ['services/one.webp', 'services/two.webp', 'services/thumbnails/card/one.webp'];
        foreach ($paths as $path) {
            $disk->put($path, 'photo');
        }
        DB::table('dealer_feed_listings')->insert(['service_id' => 3, 'feed_missing_since' => now()->subDay(), 'feed_withdrawn' => 1]);
        $url = route('admin.services.destroy', 3);
        $this->delete($url)->assertSessionHas('success');
        $listing = Service::onlyTrashed()->findOrFail(3);
        self::assertSame('expired', $listing->status);
        self::assertNull($listing->images);
        self::assertNull(DB::table('dealer_feed_listings')->value('feed_missing_since'));
        self::assertSame(0, DB::table('dealer_feed_listings')->value('feed_withdrawn'));
        $disk->assertMissing($paths);
        $this->post(route('admin.services.toggle', 3))->assertSessionHas('error');
        $this->delete($url)->assertSessionHas('error');
        self::assertSame($listing->getAttributes(), Service::onlyTrashed()->findOrFail(3)->getAttributes());
    }

    public function test_bulk_trash_accepts_deactivated_ads_with_or_without_photos_and_skips_trash(): void
    {
        $this->post(route('admin.services.toggle', 2), ['target_status' => 'deactivated'])->assertSessionHas('success');
        $alreadyTrashed = Service::onlyTrashed()->findOrFail(4);
        $this->post(route('admin.services.bulk'), ['action' => 'soft_delete', 'ids' => '2,3,4'])->assertSessionHas('success');
        foreach ([2, 3] as $id) {
            $listing = Service::onlyTrashed()->findOrFail($id);
            self::assertSame('expired', $listing->status);
            self::assertNull($listing->images);
        }
        self::assertSame($alreadyTrashed->getAttributes(), $alreadyTrashed->fresh()->getAttributes());
        self::assertSame('active', Service::findOrFail(1)->status);
    }

    public function test_last_photo_removal_does_not_move_a_deactivated_listing_to_trash(): void
    {
        foreach (['one.webp', 'two.webp'] as $image) {
            $this->delete(route('admin.services.deleteImage', 3), ['image' => $image])->assertSessionHas('success');
        }
        $listing = Service::onlyTrashed()->findOrFail(3);
        self::assertTrue($listing->isDeactivated());
        self::assertSame([], $listing->images);
        $this->post(route('admin.services.toggle', 3))->assertSessionHas('success');
        self::assertSame('active', Service::findOrFail(3)->status);
    }

    public function test_explicit_delete_actions_still_work_and_trash_stays_out_of_activation(): void
    {
        $disk = Storage::disk('public');
        $disk->put('services/one.webp', 'photo');
        $this->delete(route('admin.services.destroy', 1))->assertSessionHas('success');
        $disk->assertMissing('services/one.webp');
        self::assertNull(Service::onlyTrashed()->findOrFail(1)->images);
        $this->post(route('admin.services.bulk'), ['action' => 'activate', 'ids' => '1'])->assertSessionHas('success');
        self::assertTrue(Service::onlyTrashed()->findOrFail(1)->trashed());
        $this->delete(route('admin.services.destroy', 1), ['force' => 1])->assertSessionHas('success');
        self::assertNull(Service::withTrashed()->find(1));
    }
}
