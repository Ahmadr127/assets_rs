<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Penulis audit log otomatis.
 *
 * Dipanggil dari listener event Eloquent global di AppServiceProvider, jadi
 * seluruh model aplikasi tercatat tanpa perlu menambahkan trait/observer satu
 * per satu.
 */
class AuditLogger
{
    /**
     * Model yang tidak perlu diaudit: tabel audit itu sendiri, log import
     * (data diagnostik yang sangat banyak), dan token Sanctum lama.
     *
     * @var list<class-string>
     */
    private const EXCLUDED_MODELS = [
        AuditLog::class,
        \App\Models\ImportLog::class,
        \Laravel\Sanctum\PersonalAccessToken::class,
    ];

    /**
     * Nama atribut yang isinya tidak boleh masuk audit log.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'remember_token',
        'token',
        'access_token',
        'refresh_token',
        'plain_text_token',
        'secret',
        'api_key',
        'api_secret',
    ];

    public function isExcluded(Model $model): bool
    {
        foreach (self::EXCLUDED_MODELS as $class) {
            if ($model instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(string $event, Model $model, array $old, array $new): void
    {
        if ($this->isExcluded($model)) {
            return;
        }

        try {
            AuditLog::create([
                'user_id' => Auth::id(),
                'event' => $event,
                'auditable_type' => $model->getMorphClass(),
                'auditable_id' => $model->getKey() === null ? null : (string) $model->getKey(),
                'old_values' => $old === [] ? null : $this->sanitize($old),
                'new_values' => $new === [] ? null : $this->sanitize($new),
                'url' => $this->url(),
                'method' => $this->method(),
                'ip_address' => $this->ipAddress(),
                'user_agent' => $this->userAgent(),
            ]);
        } catch (Throwable $e) {
            // Audit tidak boleh menggagalkan operasi bisnis, tetapi kegagalan
            // harus terlihat di log aplikasi.
            Log::error('Gagal menulis audit log', [
                'event' => $event,
                'model' => $model::class,
                'key' => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            $normalized = strtolower((string) $key);

            if ($this->isSensitive($normalized)) {
                $values[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $values[$key] = $this->sanitize($value);
            }
        }

        return $values;
    }

    private function isSensitive(string $key): bool
    {
        return in_array($key, self::SENSITIVE_KEYS, true)
            || str_contains($key, 'password')
            || str_ends_with($key, '_token')
            || str_ends_with($key, '_secret');
    }

    private function hasHttpContext(): bool
    {
        return ! app()->runningInConsole() || app()->runningUnitTests();
    }

    private function url(): ?string
    {
        return $this->hasHttpContext() ? mb_substr(request()->fullUrl(), 0, 2048) : null;
    }

    private function method(): ?string
    {
        return $this->hasHttpContext() ? request()->method() : null;
    }

    private function ipAddress(): ?string
    {
        return $this->hasHttpContext() ? request()->ip() : null;
    }

    private function userAgent(): ?string
    {
        if (! $this->hasHttpContext()) {
            return null;
        }

        $agent = (string) request()->userAgent();

        return $agent === '' ? null : $agent;
    }
}
