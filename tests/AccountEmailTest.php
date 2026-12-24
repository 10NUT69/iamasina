<?php

use App\Http\Middleware\TrackVisit;
use App\Models\User;
use App\Models\Service;
use App\Notifications\ServicePublishedConfirmation;
use App\Notifications\MissingServiceImagesReminder;
use App\Models\EmailNotificationLog as Email;
use App\Services\AccountEmails;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

final class AccountEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'testing');
        $this->withoutMiddleware(TrackVisit::class);
        $this->freezeSecond();
        config([
            'database.default' => 'account_test',
            'database.connections.account_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array',
            'hashing.bcrypt.rounds' => 4,
        ]);
        Notification::fake();
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT UNIQUE,
            email_verified_at DATETIME, user_type TEXT, is_active INTEGER DEFAULT 1, is_admin INTEGER DEFAULT 0,
            password TEXT, company_name TEXT, phone TEXT, cui TEXT, address TEXT, remember_token TEXT,
            created_at DATETIME, updated_at DATETIME)');
        DB::statement('CREATE TABLE password_reset_tokens (email TEXT PRIMARY KEY, token TEXT, created_at DATETIME)');
        DB::statement('CREATE TABLE services (id INTEGER PRIMARY KEY, status TEXT, published_at DATETIME,
            user_id INTEGER, title TEXT, slug TEXT, brand_id INTEGER, model_id INTEGER, is_active INTEGER,
            deleted_at DATETIME, images TEXT, price_value REAL, currency TEXT)');
        DB::statement('CREATE TABLE dealer_feed_listings (service_id INTEGER)');
        foreach (['car_brands', 'car_models'] as $table) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)");
            DB::table($table)->insert(['id' => 1, 'name' => $table === 'car_brands' ? 'Audi' : 'A4']);
        }
        (require database_path('migrations/2026_05_30_080000_create_email_notification_logs_table.php'))->up();
        (require database_path('migrations/2026_12_23_161000_schedule_account_emails.php'))->up();
    }

    private function account(): User
    {
        return User::create(['name' => 'Test', 'email' => 'test@example.org',
            'user_type' => 'individual', 'password' => 'demo-password'])->refresh();
    }

    private function listing(User $user, int $id, array $fields = []): Service
    {
        DB::table('services')->insert($fields + [
            'id' => $id, 'user_id' => $user->id, 'title' => 'Audi A4', 'slug' => 'audi-a4',
            'brand_id' => 1, 'model_id' => 1, 'status' => 'active', 'is_active' => true,
            'published_at' => now(), 'images' => '[]', 'price_value' => 12500, 'currency' => 'EUR',
        ]);
        return Service::findOrFail($id);
    }

    public function test_ten_publications_in_one_batch_recheck_photos_status_and_feed(): void
    {
        $user = $this->account();
        $user->markEmailAsVerified();
        $emails = app(AccountEmails::class);
        foreach (range(1, 10) as $id) {
            $emails->publication($this->listing($user, $id));
            $this->travel(5)->minutes();
        }
        DB::table('services')->where('id', 1)->update(['images' => '["first.webp"]']);
        DB::table('services')->where('id', 2)->update(['is_active' => false]);
        DB::table('dealer_feed_listings')->insert(['service_id' => 3]);
        self::assertSame(10, Email::sole()->service_count);
        $this->travel(24)->minutes();
        self::assertSame(0, $emails->sendDue());
        $this->travel(1)->minute();
        self::assertSame(1, $emails->sendDue());
        self::assertSame(0, $emails->sendDue());
        self::assertSame(8, Email::sole()->service_count);
        $mail = Notification::sent($user, ServicePublishedConfirmation::class)->sole()->toMail($user);
        $html = (string) $mail->render();
        self::assertStringContainsString('8 anunțuri', $mail->subject);
        self::assertStringContainsString('audi-a4-1"', $html);
        self::assertStringNotContainsString('audi-a4-2"', $html);
        self::assertStringContainsString(route('services.edit', 4).'?pas=poze', $html);
        self::assertStringNotContainsString(route('services.edit', 1), $html);
        self::assertStringContainsString('Reactualizează', $html);
        self::assertSame(2, substr_count($html, 'href="'.route('account.index', ['tab' => 'anunturi']).'"'));
    }

    public function test_verification_releases_only_recent_publications_and_displays_the_cover(): void
    {
        $user = $this->account();
        $emails = app(AccountEmails::class);
        $emails->publication($this->listing($user, 1));
        $this->travel(25)->hours();
        $emails->publication($this->listing($user, 2, ['images' => '["audi.webp"]']));
        $this->travel(31)->minutes();
        self::assertSame(0, $emails->sendDue());
        $user->markEmailAsVerified();
        self::assertSame(1, $emails->sendDue());
        $mail = Notification::sent($user, ServicePublishedConfirmation::class)->sole()->toMail($user);
        $html = (string) $mail->render();
        self::assertStringContainsString('audi.webp', $html);
        self::assertStringContainsString('12.500 EUR', $html);
        self::assertStringContainsString('Reactualizează', $html);
        self::assertStringContainsString(route('account.index', ['tab' => 'anunturi']), $html);
        self::assertStringNotContainsString('?pas=poze', $html);
        self::assertStringNotContainsString('audi-a4-1"', $html);
        self::assertStringContainsString('audi-a4-2', $html);
    }

    public function test_publication_deadline_is_capped_and_next_batch_is_independent(): void
    {
        $user = $this->account();
        $user->markEmailAsVerified();
        $emails = app(AccountEmails::class);
        foreach (range(1, 6) as $id) {
            $emails->publication($this->listing($user, $id));
            $this->travel(20)->minutes();
        }
        self::assertSame(1, $emails->sendDue());
        $emails->publication($this->listing($user, 7));
        $this->travel(30)->minutes();
        self::assertSame(1, $emails->sendDue());
        Notification::assertSentToTimes($user, ServicePublishedConfirmation::class, 2);
    }

    public function test_verification_can_be_deferred_without_sending_or_confirming(): void
    {
        $this->withoutVite();
        $user = $this->account();
        $this->actingAs($user)->get(route('verification.notice'))->assertOk()
            ->assertSee('Confirm mai târziu')->assertSee('href="'.route('account.index').'"', false)
            ->assertSee('Retrimite emailul')->assertSee('Modifică adresa');
        self::assertFalse($user->refresh()->hasVerifiedEmail());
        self::assertSame(0, Email::count());
    }

    public function test_gallery_link_keeps_login_destination_and_requires_ownership(): void
    {
        $owner = $this->account();
        $listing = $this->listing($owner, 1);
        $url = route('services.edit', $listing->id).'?pas=poze';
        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
        $this->post(route('login'), ['email' => $owner->email, 'password' => 'demo-password'])
            ->assertRedirect($url);
        $other = (new User)->forceFill(['id' => 2, 'is_active' => true]);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->put(route('services.update', 1), [])->assertNotFound();
    }

    public function test_registration_resend_link_and_change_of_address(): void
    {
        $this->withoutVite();
        $this->post(route('register'), [
            'user_type' => 'individual', 'name' => 'Test', 'email' => 'test@example.org',
            'password' => 'demo-password', 'password_confirmation' => 'demo-password',
        ])->assertRedirect(route('services.index'));
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->post(route('verification.send'))->assertSessionHas('error');
        $this->artisan('emails:send-pending')->assertSuccessful();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $message = (new VerifyEmail)->toMail($user);
        $url = $message->viewData['url'];
        self::assertStringContainsString('Confirmă adresa', (string) $message->render());
        $this->travel(61)->seconds();
        $this->post(route('verification.send'))->assertSessionHas('success');
        $this->artisan('emails:send-pending')->assertSuccessful();
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
        $this->get($url)->assertRedirect(route('account.index'));
        self::assertTrue($user->refresh()->hasVerifiedEmail());

        $this->actingAs($user)->postJson(route('profile.ajaxUpdate'), [
            'name' => 'Test', 'email' => 'new@example.org', 'user_type' => 'individual',
        ])->assertOk()->assertJson(['email_changed' => true]);
        self::assertFalse($user->refresh()->hasVerifiedEmail());
        $this->actingAs($user)->get($url)->assertForbidden()
            ->assertSeeText('Linkul de confirmare nu este valid')
            ->assertDontSeeText('Ești autentificat în alt cont');
        $this->artisan('emails:send-pending')->assertSuccessful();
        Notification::assertSentToTimes($user, VerifyEmail::class, 3);
    }

    public function test_dealer_created_in_admin_receives_verification(): void
    {
        $admin = $this->account();
        $admin->is_admin = true;
        config(['auth.dealer_default_password_hash' => Hash::make('dealer-test')]);
        $this->actingAs($admin)->post(route('admin.users.dealers.store'), [
            'name' => 'Dealer', 'company_name' => 'Test Auto', 'email' => 'dealer@example.org', 'phone' => '12345',
        ])->assertSessionHas('success');
        $this->artisan('emails:send-pending')->assertSuccessful();
        $dealer = User::where('user_type', 'dealer')->firstOrFail();
        Notification::assertSentToTimes($dealer, VerifyEmail::class, 1);
        $mail = Notification::sent($dealer, VerifyEmail::class)->sole()->toMail($dealer);
        foreach ([(string) $mail->render(), view($mail->view['text'], $mail->data())->render()] as $body) {
            self::assertStringContainsString('Anunțurile parcului tău', $body);
            self::assertStringNotContainsString('Cauți o mașină?', $body);
        }
    }

    public function test_verification_is_bound_to_the_account_and_expires(): void
    {
        $this->withoutVite();
        $user = $this->account();
        $url = (new VerifyEmail)->toMail($user)->viewData['url'];
        $other = User::create(['name' => 'Other', 'email' => 'other@example.org', 'user_type' => 'individual']);
        $this->actingAs($other)->get($url)->assertForbidden()
            ->assertSeeText('Ești autentificat în alt cont')
            ->assertSeeText('Acest link de confirmare aparține unui alt cont iaAuto.ro. Autentifică-te în contul pentru care ai primit emailul.')
            ->assertDontSeeText('This action is unauthorized')
            ->assertDontSee($user->email)->assertDontSee('<button', false)->assertDontSee('<form', false);
        $this->assertAuthenticatedAs($other);
        $this->travel(61)->minutes();
        $this->actingAs($user)->get($url)->assertForbidden()
            ->assertSeeText('Linkul de confirmare a expirat')
            ->assertSeeText('Retrimite emailul')
            ->assertDontSeeText('Invalid signature');
        $this->get($url.'&extra=1')->assertForbidden()
            ->assertSeeText('Linkul de confirmare nu este valid')
            ->assertDontSeeText('Linkul de confirmare a expirat');
        $this->getJson($url)->assertForbidden()->assertJsonStructure(['message']);
        self::assertFalse($user->refresh()->hasVerifiedEmail());
        self::assertFalse($other->refresh()->hasVerifiedEmail());
        self::assertSame(0, Email::count());
        $this->post(route('verification.send'))->assertSessionHas('success');
        $this->artisan('emails:send-pending')->assertSuccessful();
        $fresh = Notification::sent($user, VerifyEmail::class)->sole()->toMail($user)->viewData['url'];
        $this->get($fresh)->assertRedirect(route('account.index'));
        self::assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_unverified_publications_expire_and_disabled_accounts_cannot_receive_mail(): void
    {
        $emails = app(AccountEmails::class);
        $user = $this->account();
        $emails->publication($this->listing($user, 1));
        $this->travel(25)->hours();
        self::assertSame(0, $emails->sendDue());
        self::assertSame(Email::STATUS_CANCELLED, Email::sole()->status);
        $user->markEmailAsVerified();
        $emails->publication($this->listing($user, 2));
        $user->update(['is_active' => false]);
        $this->travel(31)->minutes();
        self::assertSame(0, $emails->sendDue());
        Notification::assertNothingSent();
    }

    public function test_failures_retry_with_backoff_and_stop_after_four_attempts(): void
    {
        $user = $this->account();
        self::assertTrue($user->sendEmailVerificationNotification());
        $dispatcher = Mockery::mock(\Illuminate\Contracts\Notifications\Dispatcher::class);
        $dispatcher->shouldReceive('send')->times(4)->andThrow(new RuntimeException('private data'));
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, $dispatcher);
        $emails = app(AccountEmails::class);
        foreach ([5, 15, 60] as $i => $delay) {
            self::assertSame(0, $emails->sendDue());
            $log = Email::sole();
            self::assertSame($i + 1, $log->attempts);
            self::assertSame(Email::STATUS_PENDING, $log->status);
            self::assertTrue($log->scheduled_at->equalTo(now()->addMinutes($delay)));
            self::assertStringNotContainsString('private data', $log->error_message);
            self::assertSame(0, $emails->sendDue());
            $this->travel($delay)->minutes();
        }
        $emails->sendDue();
        $this->travel(2)->hours();
        $emails->sendDue();
        self::assertSame(4, Email::sole()->attempts);
        self::assertSame(Email::STATUS_FAILED, Email::sole()->status);
    }

    public function test_pending_verification_is_cancelled_if_address_has_changed(): void
    {
        $user = $this->account();
        $user->sendEmailVerificationNotification();
        $user->update(['email' => 'different@example.org']);
        self::assertSame(0, app(AccountEmails::class)->sendDue());
        self::assertSame(Email::STATUS_CANCELLED, Email::sole()->status);
        Notification::assertNothingSent();
    }

    public function test_morning_reminder_groups_only_eligible_manual_listings_and_rechecks_at_delivery(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(8));
        $user = $this->account();
        $user->markEmailAsVerified();
        $yesterday = ['published_at' => today()->subDay()->addHours(16)];
        foreach (range(1, 8) as $id) {
            $this->listing($user, $id, $yesterday);
        }
        $this->listing($user, 9);
        DB::table('dealer_feed_listings')->insert(['service_id' => 3]);
        DB::table('services')->where('id', 4)->update(['is_active' => false]);
        DB::table('services')->where('id', 5)->update(['status' => 'deactivated']);
        DB::table('services')->where('id', 6)->update(['deleted_at' => now()]);
        DB::table('services')->where('id', 7)->update(['images' => '["already.webp"]']);
        DB::table('services')->where('id', 8)->update(['images' => null]);
        $command = 'services:send-missing-image-reminders';
        $this->artisan($command, ['--dry-run' => true])->assertSuccessful();
        self::assertSame(0, Email::count());
        $this->artisan($command)->assertSuccessful();
        $this->artisan($command)->assertSuccessful();
        self::assertEqualsCanonicalizing([1, 2, 8], Email::sole()->service_ids);
        DB::table('services')->where('id', 2)->update(['images' => '["just-added.webp"]']);
        self::assertSame(1, app(AccountEmails::class)->sendDue());
        $notice = Notification::sent($user, MissingServiceImagesReminder::class)->sole();
        self::assertSame([1, 8], $notice->serviceIds());
        $message = $notice->toMail($user);
        $html = (string) $message->render();
        $plain = view($message->view['text'], $message->viewData)->render();
        foreach ([$html, $plain] as $body) {
            self::assertStringContainsString(route('services.edit', 1).'?pas=poze', $body);
            self::assertStringContainsString(route('services.edit', 8).'?pas=poze', $body);
            self::assertStringNotContainsString(route('services.edit', 2), $body);
        }
        $this->artisan($command)->assertSuccessful();
        self::assertSame(0, app(AccountEmails::class)->sendDue());
        self::assertSame(1, Email::count());
    }

    public function test_unverified_or_recently_notified_users_do_not_receive_a_second_warning(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(8));
        $user = $this->account();
        $service = $this->listing($user, 1, ['published_at' => today()->subDay()->addHours(23)]);
        $command = 'services:send-missing-image-reminders';
        $this->artisan($command)->assertSuccessful();
        self::assertSame(0, Email::count());
        $user->markEmailAsVerified();
        $emails = app(AccountEmails::class);
        $emails->publication($service);
        $this->travel(30)->minutes();
        self::assertSame(1, $emails->sendDue());
        $this->artisan($command)->assertSuccessful();
        self::assertSame(1, Email::count());
        $this->travel(7)->hours();
        $this->artisan($command)->assertSuccessful();
        self::assertSame(2, Email::count());
        DB::table('services')->where('id', 1)->update(['images' => '["late.webp"]']);
        self::assertSame(0, $emails->sendDue());
        Notification::assertNotSentTo($user, MissingServiceImagesReminder::class);
    }

    public function test_real_mail_channel_renders_signed_link_html_and_plain_text_in_memory(): void
    {
        $this->travelTo(today()->addHours(12));
        Notification::swap(new \Illuminate\Notifications\ChannelManager($this->app));
        $transport = app('mailer')->getSymfonyTransport();
        self::assertInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class, $transport);
        $user = $this->account();
        $user->sendEmailVerificationNotification();
        $emails = app(AccountEmails::class);
        self::assertSame(1, $emails->sendDue());
        $verification = $transport->messages()->sole()->getOriginalMessage();
        self::assertStringContainsString('Confirmă adresa', $verification->getHtmlBody());
        foreach ([$verification->getHtmlBody(), $verification->getTextBody()] as $body) {
            self::assertStringContainsString('Bine ai venit, Test!', $body);
            self::assertStringNotContainsString('Salut, Test!', $body);
            self::assertStringContainsString('Cauți o mașină?', $body);
            self::assertStringContainsString('Vinzi o mașină?', $body);
            self::assertStringNotContainsString('fotografii', $body);
        }
        self::assertStringContainsString('iaauto-logo-email.png', $verification->getHtmlBody());
        preg_match('~https?://\S+/verify-email/\S+~', $verification->getTextBody(), $url);
        $this->actingAs($user)->get($url[0])->assertRedirect(route('account.index'));
        self::assertTrue($user->refresh()->hasVerifiedEmail());

        $emails->publication($this->listing($user, 1));
        $this->travel(30)->minutes();
        self::assertSame(1, $emails->sendDue());
        $this->travelTo(today()->addDay()->addHours(8));
        $this->artisan('services:send-missing-image-reminders')->assertSuccessful();
        self::assertSame(1, $emails->sendDue());
        self::assertCount(3, $transport->messages());
        foreach ($transport->messages()->skip(1) as $sent) {
            $message = $sent->getOriginalMessage();
            self::assertSame($user->email, $message->getTo()[0]->getAddress());
            self::assertStringContainsString('iaauto-logo-email.png', $message->getHtmlBody());
            foreach ([$message->getHtmlBody(), $message->getTextBody()] as $body) {
                self::assertStringContainsString(route('services.edit', 1).'?pas=poze', $body);
                if ($message->getSubject() === 'Anunțul tău a fost publicat') {
                    self::assertStringContainsString('Reactualizează', $body);
                    self::assertStringContainsString('de mai multe ori pe zi', $body);
                    self::assertStringContainsString(route('account.index', ['tab' => 'anunturi']), $body);
                }
            }
        }
    }

    public function test_reminder_retry_excludes_photos_added_after_a_transport_failure(): void
    {
        $user = $this->account();
        $user->markEmailAsVerified();
        $this->listing($user, 1, ['published_at' => today()->subDay()]);
        $this->artisan('services:send-missing-image-reminders')->assertSuccessful();
        $dispatcher = Mockery::mock(\Illuminate\Contracts\Notifications\Dispatcher::class);
        $dispatcher->shouldReceive('send')->once()->andThrow(new RuntimeException('offline'));
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, $dispatcher);
        $emails = app(AccountEmails::class);
        $emails->sendDue();
        self::assertSame(Email::STATUS_PENDING, Email::sole()->status);
        DB::table('services')->update(['images' => '["added.webp"]']);
        $this->travel(5)->minutes();
        $emails->sendDue();
        self::assertSame(Email::STATUS_CANCELLED, Email::sole()->status);
    }

    public function test_unverified_owner_can_still_reset_password(): void
    {
        $user = $this->account();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $notice = Notification::sent($user, ResetPassword::class)->sole();
        $mail = $notice->toMail($user);
        self::assertSame('Resetare parolă iaAuto.ro', $mail->subject);
        $html = (string) $mail->render();
        self::assertStringContainsString('iaauto-logo-email.png', $html);
        self::assertStringContainsString('href="'.e($mail->viewData['url']).'"', $html);
        self::assertStringContainsString($notice->token, $html);
        self::assertStringNotContainsString('Reactualizează', $html);
        $this->post(route('password.store'), ['token' => $notice->token, 'email' => $user->email,
            'password' => 'changed-password', 'password_confirmation' => 'changed-password'])->assertSessionHasNoErrors();
        self::assertTrue(Hash::check('changed-password', $user->refresh()->password));
        self::assertFalse($user->hasVerifiedEmail());
    }

    public function test_migration_preserves_existing_daily_reminder_and_handles_rollback(): void
    {
        $migration = require database_path('migrations/2026_12_23_161000_schedule_account_emails.php');
        $migration->down();
        $user = $this->account();
        DB::table('email_notification_logs')->insert([
            'user_id' => $user->id, 'notification_type' => Email::TYPE_MISSING_SERVICE_IMAGES,
            'service_ids' => '[1]', 'service_count' => 1, 'period_date' => today()->toDateString(),
            'period_start' => today(), 'period_end' => today()->endOfDay(), 'status' => Email::STATUS_SENT,
        ]);
        $migration->up();
        self::assertSame('daily', Email::sole()->batch_key);
        self::assertSame([1], app(AccountEmails::class)->coveredIds($user));
        self::assertSame(0, app(AccountEmails::class)->sendDue());
        Notification::assertNothingSent();
    }
}
