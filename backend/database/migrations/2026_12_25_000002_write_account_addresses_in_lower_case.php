<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * SQLite tells Jane@example.com and jane@example.com apart, MySQL does not.
     * From now on every address is saved in lower case.
     */
    public function up(): void
    {
        $emails = DB::table('users')->orderBy('id')->pluck('email', 'id');
        $lower = $emails->map(fn (string $email) => Str::lower($email));
        if ($twice = $lower->duplicates()->unique()->implode(', ')) {
            throw new RuntimeException("These addresses belong to more than one account: $twice. Give all but one of them another address and run the migration again.");
        }
        foreach ($lower->diffAssoc($emails) as $id => $email) {
            DB::table('users')->where('id', $id)->update(['email' => $email]);
        }
    }

    public function down(): void
    {
        // The addresses work as they are.
    }
};
