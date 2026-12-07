<?php

namespace App\Providers;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register custom middleware
        $this->app['router']->aliasMiddleware('permission', \App\Http\Middleware\CheckPermission::class);
        $this->app['router']->aliasMiddleware('api.permission', \App\Http\Middleware\CheckApiPermission::class);

        $this->registerAuditListeners();

        // Force HTTPS in production (required for Cloudflare/reverse proxy)
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Rekam semua perubahan model Eloquent secara otomatis.
     *
     * Listener wildcard dipakai agar tidak perlu mendaftarkan observer untuk
     * setiap model. Mass update/delete lewat query builder tidak memicu event
     * Eloquent; bagian itu ditangani di service terkait bila diperlukan.
     */
    private function registerAuditListeners(): void
    {
        Event::listen([
            'eloquent.created: *',
            'eloquent.updated: *',
            'eloquent.deleted: *',
            'eloquent.restored: *',
        ], function (string $eventName, array $payload): void {
            if (! preg_match('/^eloquent\.(created|updated|deleted|restored): (.+)$/', $eventName, $matches)) {
                return;
            }

            $model = $payload[0] ?? null;

            if (! $model instanceof Model) {
                return;
            }

            $logger = $this->app->make(AuditLogger::class);

            if ($logger->isExcluded($model)) {
                return;
            }

            $event = $matches[1];
            $old = [];
            $new = [];

            if ($event === 'updated') {
                $changed = array_keys($model->getChanges());

                // Perubahan timestamp saja bukan perubahan data bisnis.
                $timestampColumn = $model->getUpdatedAtColumn();

                if ($timestampColumn !== null) {
                    $changed = array_values(array_diff($changed, [$timestampColumn]));
                }

                if ($changed === []) {
                    return;
                }

                $old = array_intersect_key($model->getOriginal(), array_flip($changed));
                $new = array_intersect_key($model->getAttributes(), array_flip($changed));
            } elseif ($event === 'deleted') {
                $old = $model->getOriginal();
            } else {
                // created / restored
                $new = $model->getAttributes();
            }

            $logger->record($event, $model, $old, $new);
        });
    }
}
