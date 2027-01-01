<?php

use App\Support\Username;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Having a username used to be what made a profile public. Now everyone gets
 * one, so being public is a setting of its own, on only for those who had it on.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite keeps the new column if the next step fails, and then this has to run again.
        if (! Schema::hasColumn('users', 'public_profile')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('public_profile')->default(false);
            });
        }

        DB::transaction(function () {
            DB::table('users')->whereNotNull('username')->update(['public_profile' => true]);

            // People who haven't chosen a name yet get a username when they do.
            DB::table('users')->whereNull('username')->whereNotNull('name')->whereNull('deleted_at')
                ->orderBy('id')->get(['id', 'name'])
                ->each(fn ($user) => DB::table('users')->where('id', $user->id)
                    ->update(['username' => Username::from($user->name)]));
        });
    }

    public function down(): void
    {
        // A username means a public profile again, so only public ones may keep theirs.
        DB::table('users')->where('public_profile', false)->update(['username' => null]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('public_profile');
        });
    }
};
