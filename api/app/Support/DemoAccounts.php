<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The shared accounts of a public demo (config paydesk.demo).
 *
 * When demo mode is on, OtpService returns the login code of these accounts to
 * the client instead of emailing it, and GET /demo lists them for the login
 * page. Off (the default), nothing here has any effect.
 */
class DemoAccounts
{
    public function enabled(): bool
    {
        return (bool) config('paydesk.demo.enabled');
    }

    /** Is this one of the shared demo accounts (and is demo mode on)? */
    public function isDemo(User $user): bool
    {
        return $this->enabled() && $this->emails()->contains(mb_strtolower($user->email));
    }

    /**
     * The demo accounts that exist, in the configured order, for the login page.
     *
     * @return list<array{email: string, role: string, name: string}>
     */
    public function listing(): array
    {
        $emails = $this->emails();
        $users = User::query()->whereIn('email', $emails->all())->get()->keyBy(fn (User $u) => mb_strtolower($u->email));

        return $emails
            ->filter(fn (string $email) => $users->has($email))
            ->map(fn (string $email) => [
                'email' => $users[$email]->email,
                'role' => $users[$email]->role->value,
                'name' => $users[$email]->name,
            ])
            ->values()
            ->all();
    }

    public function password(): string
    {
        return (string) config('paydesk.demo.password');
    }

    /** @return Collection<int, string> lower-cased, without blanks */
    private function emails(): Collection
    {
        return collect(explode(',', (string) config('paydesk.demo.accounts')))
            ->map(fn (string $email) => mb_strtolower(trim($email)))
            ->filter()
            ->values();
    }
}
