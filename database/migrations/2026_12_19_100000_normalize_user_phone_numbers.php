<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Téléphone des utilisateurs : colonne (si absente) et passage au format E.164 "+2250708123456"
 * (anciennement "+225 07 08 12 34 56"). La recherche par téléphone se fait alors sur une valeur unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('phone', 30)->nullable()->unique()->after('email');
            });

            return;
        }

        DB::table('users')->whereNotNull('phone')->orderBy('id')->select(['id', 'phone'])
            ->chunkById(500, function ($users) {
                foreach ($users as $user) {
                    $normalized = PhoneNumber::normalize($user->phone);

                    if ($normalized !== null && $normalized !== $user->phone) {
                        DB::table('users')->where('id', $user->id)->update(['phone' => $normalized]);
                    }
                }
            });
    }

    public function down(): void
    {
        DB::table('users')->whereNotNull('phone')->orderBy('id')->select(['id', 'phone'])
            ->chunkById(500, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')->where('id', $user->id)->update(['phone' => PhoneNumber::format($user->phone)]);
                }
            });
    }
};
