<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RotateDefaultPasswords extends Command
{
    protected $signature = 'security:default-passwords {--rotate : Replace passwords matching the old demo password}';
    protected $description = 'Detect old demo passwords and optionally replace them with individual random passwords';

    public function handle(): int
    {
        $users = User::all()->filter(fn (User $user) => Hash::check('password', $user->password));
        $this->info('Accounts using the old default password: '.$users->count());
        if (!$this->option('rotate') || $users->isEmpty()) {
            return self::SUCCESS;
        }
        $directory = storage_path('app/private/security');
        File::ensureDirectoryExists($directory);
        $file = $directory.'/rotated-passwords-'.now()->format('Ymd-His').'-'.Str::random(8).'.txt';
        $credentials = $users->mapWithKeys(fn (User $user) => [$user->email => Str::random(48)]);
        $contents = "Private credentials: change these passwords after login and delete this file.\n\n";
        foreach ($credentials as $email => $password) {
            $contents .= $email."\t".$password."\n";
        }
        if (file_put_contents($file, $contents, LOCK_EX) === false) {
            $this->error('Could not save private credentials; no password was changed.');
            return self::FAILURE;
        }
        chmod($file, 0600);
        try {
            DB::transaction(function () use ($users, $credentials) {
                foreach ($users as $user) {
                    $user->update(['password' => Hash::make($credentials[$user->email])]);
                    $user->tokens()->delete();
                }
            });
        } catch (\Throwable $error) {
            unlink($file);
            throw $error;
        }
        $this->info('Rotated '.$users->count().' passwords and revoked their API tokens.');
        $this->info('Private credentials file: '.$file);
        return self::SUCCESS;
    }
}
