<?php

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Question\Question;

$promptPassword = static function (Command $command): ?string {
    // Match web password input exactly. Only discard terminal line endings.
    $readPassword = static function (string $prompt) use ($command): ?string {
        $question = (new Question($prompt))
            ->setHidden(true)
            ->setHiddenFallback(false)
            ->setTrimmable(false)
            ->setNormalizer(fn (?string $value) => $value === null ? null : rtrim($value, "\r\n"));

        return $command->getOutput()->askQuestion($question);
    };
    $password = $readPassword('Password (minimum 14 characters, maximum 72 bytes)');
    $validator = validator(compact('password'), [
        'password' => 'required|string|min:14',
    ]);
    if ($validator->fails() || strlen($password) > 72 || str_contains($password, "\0")) {
        $command->error('Password must contain at least 14 characters, at most 72 bytes and no null bytes.');

        return null;
    }
    if ($password !== $readPassword('Confirm password')) {
        $command->error('Password confirmation failed.');

        return null;
    }

    return $password;
};

Artisan::command('admin:create', function () use ($promptPassword) {
    $email = strtolower(trim((string) $this->ask('Administrator email')));
    $validator = validator(compact('email'), ['email' => 'required|email|max:254|unique:users']);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    $password = $promptPassword($this);
    if ($password === null) {
        return 1;
    }
    $user = new User(['name' => 'Administrator', 'email' => $email, 'password' => $password]);
    $user->is_admin = true;
    $user->save();
    $this->info('Administrator created.');
})->purpose('Create an InfraWatch administrator');

Artisan::command('admin:reset-password', function () use ($promptPassword) {
    $email = strtolower(trim((string) $this->ask('Administrator email')));
    $admins = User::where('email', $email)->where('is_admin', true);
    $id = (clone $admins)->value('id');
    if ($id === null) {
        $this->error('Administrator account not found.');

        return 1;
    }

    $db = $admins->getConnection();
    if (config('session.driver') !== 'database' ||
        (config('session.connection') ?? config('database.default')) !== $db->getName()) {
        $this->error('Reset requires database sessions on the user database connection.');

        return 1;
    }

    $password = $promptPassword($this);
    if ($password === null) {
        return 1;
    }

    try {
        $hash = Hash::make($password);
        $db->transaction(function () use ($admins, $id, $hash, $db) {
            // Recheck identity and privileges after the interactive prompts.
            $admin = $admins->lockForUpdate()->findOrFail($id);
            $admin->password = $hash;
            $admin->setRememberToken(null);
            if (! $admin->save()) {
                throw new RuntimeException('Update cancelled.');
            }
            $db->table(config('session.table'))->where('user_id', $id)->delete();
        });
    } catch (Throwable) {
        // Query exceptions may contain sensitive bindings.
        $this->error('Password reset failed. Check the account and database session configuration.');

        return 1;
    }

    $this->info('Administrator password reset. Existing sessions and remember-me tokens revoked.');

    return 0;
})->purpose('Reset an InfraWatch administrator password and revoke existing sessions');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
