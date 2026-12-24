<?php

namespace App\Providers;

use App\Models\Service;
use App\Models\User;
use App\Services\ServicePriceNormalizer;
use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ServicePriceNormalizer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production') && parse_url(config('app.url'), PHP_URL_SCHEME) === 'https') {
            URL::forceScheme('https');
        }

        Password::defaults(function () {
            return Password::min(6);
        });

        View::composer('admin.*', function ($view) {
            $view->with('adminSidebarStats', Cache::remember('admin.sidebar.stats', now()->addMinute(), function () {
                $todayStart = now()->startOfDay();
                $todayEnd = now()->endOfDay();

                return [
                    'pending_services' => Service::whereNull('deleted_at')->where('status', 'pending')->count(),
                    'active_services' => Service::whereNull('deleted_at')->where('status', 'active')->count(),
                    'total_services' => Service::whereNull('deleted_at')->count(),
                    'new_services_today' => Service::publishedToday()->count(),
                    'total_users' => User::count(),
                    'new_users_today' => User::whereBetween('created_at', [$todayStart, $todayEnd])->count(),
                ];
            }));
        });

        VerifyEmail::toMailUsing(fn ($user, $url) => (new MailMessage)
            ->subject('Confirmă adresa ta de email pe iaAuto.ro')
            ->view(['html' => 'emails.verify', 'text' => 'emails.verify-text'], [
                'user' => $user, 'url' => $url, 'minutes' => config('auth.verification.expire', 60),
            ]));

        // Customizăm emailul de resetare parolă
        ResetPassword::toMailUsing(function ($notifiable, $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject('Resetare parolă iaAuto.ro')
                ->view([
                    'html' => 'emails.password-reset',
                    'text' => 'emails.password-reset-text',
                ], [
                    'url' => $url,
                ]);
        });
    }
}
