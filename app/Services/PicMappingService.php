<?php

namespace App\Services;

use App\Models\FixedAsset;
use App\Models\PicAlias;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PicMappingService
{
    private ?Collection $users = null;

    public function __construct(private readonly PicNameNormalizer $normalizer) {}

    public function normalize(string $legacyPic): string
    {
        return $this->normalizer->normalize($legacyPic);
    }

    /**
     * Saran kandidat user untuk satu teks PIC lama.
     *
     * @return array{normalized:string, recommendation:string, candidates:array<int, array<string, mixed>>}
     */
    public function suggest(string $legacyPic, int $limit = 3): array
    {
        $normalized = $this->normalizer->normalize($legacyPic);

        if ($normalized === '') {
            return [
                'normalized' => '',
                'recommendation' => 'ignore',
                'candidates' => [],
            ];
        }

        $candidates = [];

        foreach ($this->users() as $user) {
            $candidate = $this->normalizer->normalize((string) $user->nama_lengkap);

            if ($candidate === '') {
                continue;
            }

            $confidence = $this->similarity($normalized, $candidate);

            if ($confidence < 0.35) {
                continue;
            }

            $candidates[] = [
                'user_id' => $user->id,
                'nama_lengkap' => $user->display_name,
                'unit' => $user->unit?->nama_unit,
                'confidence' => $confidence,
            ];
        }

        usort($candidates, fn (array $a, array $b) => $b['confidence'] <=> $a['confidence']);

        $candidates = array_slice($candidates, 0, $limit);
        $best = $candidates[0]['confidence'] ?? 0.0;
        $exactCount = count(array_filter($candidates, fn (array $c) => $c['confidence'] >= 0.9999));

        $recommendation = match (true) {
            $best >= 0.9999 && $exactCount === 1 => 'auto_map',
            $best >= 0.5 => 'review',
            default => 'unmatched',
        };

        return [
            'normalized' => $normalized,
            'recommendation' => $recommendation,
            'candidates' => $candidates,
        ];
    }

    /**
     * Simpan/ubah alias. Status `mapped` wajib punya user aset yang valid.
     */
    public function saveAlias(
        string $alias,
        ?int $userId,
        string $status = PicAlias::STATUS_PENDING,
        ?float $confidence = null,
        ?string $notes = null,
        ?int $verifiedBy = null
    ): PicAlias {
        $alias = trim($alias);

        if ($alias === '') {
            throw ValidationException::withMessages([
                'alias' => 'Teks PIC tidak boleh kosong.',
            ]);
        }

        if (! in_array($status, [PicAlias::STATUS_PENDING, PicAlias::STATUS_MAPPED, PicAlias::STATUS_IGNORED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status alias tidak valid.',
            ]);
        }

        if ($status === PicAlias::STATUS_MAPPED) {
            if (! $userId) {
                throw ValidationException::withMessages([
                    'user_id' => 'User wajib dipilih untuk status mapped.',
                ]);
            }

            if (! User::whereKey($userId)->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => 'User tidak ditemukan di tabel user aset.',
                ]);
            }
        }

        if ($status === PicAlias::STATUS_IGNORED) {
            $userId = null;
        }

        return PicAlias::updateOrCreate(
            ['alias' => $alias],
            [
                'normalized_alias' => $this->normalizer->normalize($alias),
                'user_id' => $userId,
                'status' => $status,
                'confidence' => $confidence,
                'notes' => $notes,
                'verified_by' => $status === PicAlias::STATUS_PENDING ? null : $verifiedBy,
                'verified_at' => $status === PicAlias::STATUS_PENDING ? null : now(),
            ]
        );
    }

    /**
     * Terapkan satu alias ke semua aset dengan teks PIC yang sama.
     * Mengembalikan jumlah aset yang terhubung.
     */
    public function apply(PicAlias $alias): int
    {
        if ($alias->status !== PicAlias::STATUS_MAPPED || ! $alias->user_id) {
            return 0;
        }

        if (! User::whereKey($alias->user_id)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => "User {$alias->user_id} untuk alias '{$alias->alias}' tidak ditemukan.",
            ]);
        }

        return $this->applyToAssets($alias->alias, (int) $alias->user_id);
    }

    /**
     * Terapkan semua alias mapped. Alias dengan user yatim dilewati.
     *
     * @return array{aliases:int, assets:int, skipped:int}
     */
    public function applyAll(?callable $onSkip = null): array
    {
        $stats = ['aliases' => 0, 'assets' => 0, 'skipped' => 0];
        $validUserIds = array_flip(User::pluck('id')->all());

        PicAlias::query()
            ->mapped()
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->chunkById(100, function (Collection $aliases) use (&$stats, $validUserIds, $onSkip) {
                foreach ($aliases as $alias) {
                    if (! isset($validUserIds[$alias->user_id])) {
                        $stats['skipped']++;
                        $onSkip?->__invoke($alias, 'User tidak ditemukan');

                        continue;
                    }

                    $stats['aliases']++;
                    $stats['assets'] += $this->applyToAssets($alias->alias, (int) $alias->user_id);
                }
            });

        return $stats;
    }

    /**
     * Terapkan alias ke aset satu per satu agar event Eloquent (dan audit log)
     * tetap berjalan. Mass update query builder tidak memicu event model.
     */
    private function applyToAssets(string $legacyPic, int $userId): int
    {
        $count = 0;

        FixedAsset::query()
            ->where('pic', $legacyPic)
            ->orderBy('id')
            ->chunkById(200, function (Collection $assets) use ($userId, &$count): void {
                foreach ($assets as $asset) {
                    if ((int) $asset->pic_user_id !== $userId) {
                        $asset->update(['pic_user_id' => $userId]);
                    }

                    $count++;
                }
            });

        return $count;
    }

    /**
     * Resolve teks PIC lama ke user ID, hanya dari alias yang sudah `mapped`.
     * Mengembalikan null jika belum dipetakan atau kandidatnya ambigu.
     */
    public function resolveUserId(string $legacyPic): ?int
    {
        $normalized = $this->normalizer->normalize($legacyPic);

        if ($normalized === '') {
            return null;
        }

        $userIds = PicAlias::query()
            ->where('normalized_alias', $normalized)
            ->where('status', PicAlias::STATUS_MAPPED)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        return $userIds->count() === 1 ? (int) $userIds->first() : null;
    }

    /**
     * Skor 0–1. Exact normalized = 1.0.
     *
     * Base score memakai normalized Levenshtein (bukan similar_text, yang
     * terlalu longgar untuk nama pendek). Bonus diberikan jika semua token
     * alias tercakup di nama user, sehingga nama panggilan tetap muncul
     * sebagai kandidat review (bukan auto-map).
     */
    private function similarity(string $alias, string $candidate): float
    {
        if ($alias === $candidate) {
            return 1.0;
        }

        $maxLength = max(1, max(strlen($alias), strlen($candidate)));
        $score = max(0.0, 1 - (levenshtein($alias, $candidate) / $maxLength));

        $aliasTokens = array_values(array_unique(array_filter(explode(' ', $alias))));
        $candidateTokens = array_values(array_unique(array_filter(explode(' ', $candidate))));
        $intersection = count(array_intersect($aliasTokens, $candidateTokens));

        $coverage = $intersection / max(1, count($aliasTokens));
        $precision = $intersection / max(1, count($candidateTokens));
        $f1 = ($coverage + $precision) > 0
            ? (2 * $coverage * $precision) / ($coverage + $precision)
            : 0.0;

        $score = max($score, $f1 * 0.8);

        if ($coverage >= 1.0) {
            $lengthRatio = min(strlen($alias), strlen($candidate)) / $maxLength;
            $score = max($score, min(0.85, 0.5 + (0.35 * $lengthRatio)));
        }

        return round($score, 4);
    }

    private function users(): Collection
    {
        return $this->users ??= User::with('unit:id,nama_unit')
            ->whereNotNull('nama_lengkap')
            ->orderBy('nama_lengkap')
            ->get(['id', 'name', 'nama_lengkap', 'unit_id']);
    }
}
