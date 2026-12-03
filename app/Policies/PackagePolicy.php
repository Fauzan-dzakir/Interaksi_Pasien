<?php

namespace App\Policies;

use App\Models\Package;
use App\Models\User;

class PackagePolicy
{
    public function view(User $user, Package $package): bool
    {
        if ($user->isAdmin() || $user->isCssdStaff()) {
            return true;
        }

        return $user->unit_id !== null && $user->unit_id === $package->origin_unit_id;
    }

    /** Perpindahan tahap di CSSD hanya boleh dieksekusi petugas CSSD/Admin. */
    public function advanceStage(User $user): bool
    {
        return $user->isCssdStaff() || $user->isAdmin();
    }

    /** Koreksi lintas alur (mis. menandai hilang) khusus Admin. */
    public function override(User $user): bool
    {
        return $user->isAdmin();
    }
}
