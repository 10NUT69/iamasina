<?php

use App\Http\Middleware\TrackVisit;
use App\Models\Visit;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class ConsentModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'database.default' => 'consent',
            'database.connections.consent' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array', 'cache.default' => 'array',
            'services.google.analytics_id' => 'G-TEST',
            'services.facebook.pixel_id' => '12345',
        ]);
    }

    public function test_policies_offer_controls_and_describe_cookieless_measurement(): void
    {
        $this->withoutMiddleware(TrackVisit::class);
        foreach (['page.cookies', 'page.privacy'] as $name) {
            $this->get(route($name))->assertOk()->assertSeeText('Google Consent Mode v2')
                ->assertSeeText('Meta Pixel')->assertSee('cookie-consent-reject')
                ->assertSeeTextInOrder([
                    'Tu alegi, noi ținem minte.',
                    'Fie că îți cauți următoarea mașină sau vrei să o vinzi pe cea de acum, ne dorim ca totul să fie cât mai simplu pentru tine.',
                    'Google poate primi date statistice fără cookie-uri',
                    'Accept toate', 'Refuz toate', 'Administrează preferințele',
                ])
                ->assertSee('cookie-consent-withdraw')->assertSee('const publicPage = true;', false);
        }
    }

    public function test_internal_visits_omit_reset_and_verification_tokens(): void
    {
        DB::statement('CREATE TABLE visits (id INTEGER PRIMARY KEY, url TEXT, ip TEXT, user_agent TEXT,
            referer TEXT, device TEXT, browser TEXT, country TEXT, city TEXT, user_id INTEGER,
            created_at TEXT, updated_at TEXT)');
        foreach (['/reset-password/example', '/verify-email/1/example', '/anunturi-auto-de-vanzare'] as $path) {
            $request = Request::create($path);
            $request->headers->set('User-Agent', 'Mozilla/5.0 Chrome/130.0.0.0 Safari/537.36');
            app(TrackVisit::class)->handle($request, fn () => response('OK'));
        }
        self::assertSame('/anunturi-auto-de-vanzare', Visit::sole()->url);
    }

    private function scripts(string $route, bool $published = false, array $query = []): array
    {
        $request = request();
        $request->setRouteResolver(fn () => (new Route('GET', '/', fn () => null))->name($route));
        $request->query->replace($query);
        session()->put('ga4_listing_published_event', $published);
        session()->put('meta_listing_published_event', $published ? ['meta_event_id' => 'test-id'] : null);
        $html = view('layouts.app')->render();
        preg_match_all('~<script>(.*?)</script>~s', $html, $matches);

        return array_values(array_filter($matches[1], fn ($script) =>
            str_contains($script, 'iaauto_cookie_consent') || str_contains($script, 'sendListingPublishedEvent')));
    }

    public function test_tags_and_conversion_events_in_an_offline_browser_simulation(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (!$node) {
            self::markTestSkipped('Node.js required to exercise the rendered consent scripts.');
        }
        $cases = [
            'public' => $this->scripts('services.index'),
            'guest' => $this->scripts('cars.index', true),
            'owner' => $this->scripts('account.index', true, ['tab' => 'anunturi']),
        ];
        foreach (['password.reset', 'password.request', 'verification.notice', 'login', 'register',
            'messages.index', 'services.edit', 'services.create', 'account.index', 'admin.dashboard'] as $route) {
            $cases['private-'.$route] = $this->scripts($route);
        }
        $cases['private-profile'] = $this->scripts('account.index', true, ['tab' => 'profil']);
        self::assertSame([], $this->scripts('page.contract-auto'));
        config(['services.google.analytics_id' => null]);
        $cases['metaOnly'] = $this->scripts('account.index', true, ['tab' => 'anunturi']);
        config(['services.facebook.pixel_id' => null]);
        $cases['disabled'] = $this->scripts('cars.index', true);
        $process = new Process([$node, __DIR__.'/consent-mode.mjs']);
        $process->setInput(json_encode($cases, JSON_THROW_ON_ERROR))->run();
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }
}
