<?php

namespace App\Livewire\Admin;

use App\Actions\Security\InvalidateUserSessions;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.admin')]
class ProfileSettings extends Component
{
    public string $name = '';

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public ?string $profileNotice = null;

    public ?string $passwordNotice = null;

    public ?string $sessionNotice = null;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->name = (string) $user->name;
    }

    public function updateProfile(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->profileNotice = null;

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
        ]);

        $trimmedName = trim($this->name);
        if ($user->name !== $trimmedName) {
            $user->forceFill(['name' => $trimmedName])->save();

            activity('user')
                ->causedBy($user)
                ->performedOn($user)
                ->log('Memperbarui nama profil akun secara mandiri');
        }

        $this->name = $trimmedName;
        $this->profileNotice = 'Nama profil berhasil diperbarui.';
    }

    public function updatePassword(InvalidateUserSessions $invalidateSessions): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->passwordNotice = null;

        $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'new_password' => ['required', 'string', Password::min(8), 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'new_password.required' => 'Kata sandi baru wajib diisi.',
            'new_password.min' => 'Kata sandi baru minimal 8 karakter.',
            'new_password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'new_password.different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);

        $user->password = $this->new_password;
        $user->save();

        $currentSessionId = request()->hasSession() ? request()->session()->getId() : null;
        $invalidateSessions->execute($user, $currentSessionId);

        activity('user')
            ->causedBy($user)
            ->performedOn($user)
            ->log('Mengganti kata sandi akun secara mandiri dan mengeluarkan sesi perangkat lain');

        $this->reset(['current_password', 'new_password', 'new_password_confirmation']);
        $this->passwordNotice = 'Kata sandi berhasil diperbarui. Seluruh sesi pada perangkat lain telah dikeluarkan secara otomatis.';
    }

    public function logoutOtherSessions(InvalidateUserSessions $invalidateSessions): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $currentSessionId = request()->hasSession() ? request()->session()->getId() : null;
        $invalidateSessions->execute($user, $currentSessionId);

        activity('user')
            ->causedBy($user)
            ->performedOn($user)
            ->log('Mengeluarkan seluruh sesi perangkat lain secara mandiri');

        $this->sessionNotice = 'Seluruh sesi pada perangkat lain telah dikeluarkan.';
    }

    /**
     * @return array<int, array{id: string, ip_address: string, user_agent: string, last_active: string, is_current: bool}>
     */
    private function activeSessions(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        $table = (string) config('session.table', 'sessions');
        $connection = config('session.connection');

        if (! Schema::connection($connection)->hasTable($table)) {
            return [];
        }

        $currentId = request()->hasSession() ? request()->session()->getId() : '';

        return DB::connection($connection)
            ->table($table)
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(15)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'ip_address' => (string) ($row->ip_address ?? '-'),
                'user_agent' => mb_strimwidth((string) ($row->user_agent ?? 'Perangkat tidak dikenali'), 0, 96, '...'),
                'last_active' => Carbon::createFromTimestamp((int) $row->last_activity)->diffForHumans(),
                'is_current' => (string) $row->id === $currentId,
            ])
            ->all();
    }

    public function render(): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $roleName = (string) ($user->roles->first()?->name ?? '');
        $roleLabel = (string) (config('satker.roles.'.$roleName) ?? 'Pengelola');

        return view('livewire.admin.profile-settings', [
            'user' => $user,
            'roleLabel' => $roleLabel,
            'sessions' => $this->activeSessions($user),
            'isDatabaseSession' => config('session.driver') === 'database',
        ])->title('Profil & Kata Sandi');
    }
}
