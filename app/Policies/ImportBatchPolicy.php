<?php

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\User;

/**
 * Kepemilikan batch import.
 *
 * Setiap batch hanya boleh dilihat/diproses oleh user yang mengunggahnya.
 * Admin tidak mendapat pengecualian: riwayat import bersifat pribadi agar
 * file dan log antar-user tidak tercampur.
 */
class ImportBatchPolicy
{
    public function view(User $user, ImportBatch $batch): bool
    {
        return $this->owns($user, $batch);
    }

    public function update(User $user, ImportBatch $batch): bool
    {
        return $this->owns($user, $batch);
    }

    public function delete(User $user, ImportBatch $batch): bool
    {
        return $this->owns($user, $batch);
    }

    private function owns(User $user, ImportBatch $batch): bool
    {
        return (int) $batch->user_id === (int) $user->getKey();
    }
}
