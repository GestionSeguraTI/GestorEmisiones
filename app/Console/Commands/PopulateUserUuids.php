<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Str;

class PopulateUserUuids extends Command
{
    protected $signature = 'users:populate-uuids';

    protected $description = 'Populate UUIDs for all users that do not have one';

    public function handle()
    {
        $count = 0;

        User::where('uuid', '')->chunk(100, function ($users) use (&$count) {
            foreach ($users as $user) {
                $user->uuid = Str::uuid();
                $user->save();
                $count++;
            }
        });

        $this->info("UUIDs populated for {$count} users.");
    }
}
