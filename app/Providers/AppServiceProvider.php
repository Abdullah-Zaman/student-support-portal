<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Http\Middleware\RequireAnnouncementAcknowledgement;
use App\Http\Middleware\RequireOnboarding;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Support\BrandedMailMessage;
use App\Support\Insights;
use App\Support\Mail\MailSafetyGuard;
use App\Support\Mail\StudentGmailTransport;
use App\Support\Verification\CardTextReader;
use App\Support\Verification\TesseractCardTextReader;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CardTextReader::class, TesseractCardTextReader::class);
    }

    /**
     * Trust forwarded client IP, port and scheme headers only from the proxies
     * listed in TRUSTED_PROXIES. A wildcard is never accepted.
     */
    public function configureTrustedProxies(): void
    {
        $proxies = array_values(array_diff((array) config('app.trusted_proxies', []), ['*', '**']));

        if ($proxies === []) {
            return;
        }

        TrustProxies::at($proxies);
        TrustProxies::withHeaders(
            SymfonyRequest::HEADER_X_FORWARDED_FOR | SymfonyRequest::HEADER_X_FORWARDED_PORT | SymfonyRequest::HEADER_X_FORWARDED_PROTO,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureMailSafety();
        $this->configureTrustedProxies();

        Mail::extend('student-gmail', fn (): StudentGmailTransport => new StudentGmailTransport);

        RateLimiter::for('browser-reports', fn (Request $request): array => [
            Limit::perMinute((int) config('monitoring.browser_reports.per_minute_per_ip'))->by($request->ip()),
            Limit::perMinute((int) config('monitoring.browser_reports.per_minute_global'))->by('browser-reports'),
        ]);

        on('exception', fn (object $target) => IgnoreRepeatedSubmit::releaseFor($target));

        Livewire::addPersistentMiddleware([RequireAnnouncementAcknowledgement::class, RequireOnboarding::class]);

        Gate::policy(Activity::class, ActivityPolicy::class);

        Gate::define('manage-gmail', fn (User $user): bool => $user->staffRole() !== null);
        Gate::define('use-mailbox', fn (User $user): bool => $user->canUseMailbox());
        Gate::define('manage-student-emails', fn (User $user): bool => $user->hasRole(RoleName::AdminOfficer->value) && $user->department_id !== null);
        Gate::define('view-insights', fn (User $user): bool => Insights::enabledFor($user));

        VerifyEmail::toMailUsing(function ($notifiable, string $url) {
            $message = (new MailMessage)
                ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
                ->line(__('Welcome to the Software Engineering Department Student Support Portal. Please verify your university email address to activate your account.'))
                ->action(__('Verify Email Address'), $url)
                ->line(__('If you did not create an account, no further action is required.'));

            return BrandedMailMessage::finalize($message, __('Verify your email'));
        });

        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $message = (new MailMessage)
                ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
                ->line(__('You are receiving this email because we received a password reset request for your account.'))
                ->action(__('Reset Password'), $url)
                ->line(__('This password reset link will expire in :count minutes.', ['count' => config('auth.passwords.users.expire')]))
                ->line(__('If you did not request a password reset, no further action is required.'));

            return BrandedMailMessage::finalize($message, __('Reset your password'));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Model::preventLazyLoading(! app()->isProduction());

        Password::defaults(fn (): Password => Password::min(10)->uncompromised());
    }

    /**
     * Outside production, the portal's own mail (student notifications,
     * verification, password reset) is redirected to one inbox, so a
     * non-production environment pointed at a real SMTP provider never
     * emails an actual student: MAIL_STUDENTS_TO if set, else
     * MAIL_ALWAYS_TO. Staff Gmail emails are redirected only by
     * MAIL_ALWAYS_TO (see GmailSender).
     */
    protected function configureMailSafety(): void
    {
        $redirectTo = config('mail.students_to') ?: config('mail.always_to');

        if (! app()->isProduction() && is_string($redirectTo) && $redirectTo !== '') {
            Mail::alwaysTo($redirectTo);
        }

        Event::listen(MessageSending::class, function (): ?bool {
            $blockedReason = MailSafetyGuard::blockedReason();

            if ($blockedReason === null) {
                return null;
            }

            Log::warning($blockedReason);

            return false;
        });
    }
}
