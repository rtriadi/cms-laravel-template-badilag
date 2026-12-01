<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="font-serif text-2xl font-bold tracking-tight text-ink sm:text-[30px]">Profil &amp; Kata Sandi</h1>
            <p class="mt-1 text-sm text-ink-body">
                Perbarui nama tampilan, ganti kata sandi secara berkala, dan kelola sesi perangkat aktif akun Anda.
            </p>
        </div>

        <a
            href="{{ route('admin.two-factor.setup') }}"
            class="inline-flex min-h-11 w-fit shrink-0 items-center whitespace-nowrap rounded-lg border border-hairline bg-white px-4 text-xs font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary sm:min-h-10"
        >
            Kelola 2FA &amp; Kode Pemulihan
        </a>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-12">
        <!-- Identitas Profil (5 kolom) -->
        <section class="studio-card space-y-5 p-5 sm:p-6 lg:col-span-5">
            <div class="border-b border-hairline pb-3">
                <h2 class="text-base font-bold text-ink">Informasi Akun</h2>
                <p class="mt-0.5 text-xs text-ink-muted">Alamat surel dinas dan peran hanya dapat diubah oleh Super Admin.</p>
            </div>

            @if ($profileNotice)
                <div role="status" class="rounded-lg border border-emerald-200 bg-primary-soft px-3.5 py-2.5 text-xs font-medium text-primary">
                    {{ $profileNotice }}
                </div>
            @endif

            <form wire:submit="updateProfile" class="space-y-4">
                <flux:field>
                    <flux:label for="profile_name">Nama lengkap <span class="text-red-700">*</span></flux:label>
                    <flux:input id="profile_name" wire:model="name" required autocomplete="name" />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label for="profile_email">Surel dinas</flux:label>
                    <flux:input id="profile_email" type="email" :value="$user->email" disabled />
                </flux:field>

                <div class="grid grid-cols-2 gap-3 rounded-xl border border-hairline bg-mist p-3.5 text-xs">
                    <div>
                        <p class="text-ink-muted">Peran Aktif</p>
                        <p class="mt-0.5 font-semibold text-ink">{{ $roleLabel }}</p>
                    </div>
                    <div>
                        <p class="text-ink-muted">Status 2FA TOTP</p>
                        <p class="mt-0.5 font-semibold {{ $user->two_factor_confirmed_at ? 'text-emerald-800' : 'text-amber-800' }}">
                            {{ $user->two_factor_confirmed_at ? 'Aktif & Terkonfirmasi' : 'Belum Aktif' }}
                        </p>
                    </div>
                </div>

                <button
                    type="submit"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-lg bg-primary px-4 text-xs font-semibold text-white hover:bg-primary-hover sm:min-h-10 sm:w-auto"
                >
                    Simpan Nama Profil
                </button>
            </form>
        </section>

        <!-- Ganti Kata Sandi Mandiri (7 kolom) -->
        <section class="studio-card space-y-5 p-5 sm:p-6 lg:col-span-7">
            <div class="border-b border-hairline pb-3">
                <h2 class="text-base font-bold text-ink">Ganti Kata Sandi</h2>
                <p class="mt-0.5 text-xs text-ink-muted">
                    Gunakan minimal 8 karakter yang kuat. Mengganti sandi otomatis mengeluarkan seluruh sesi pada perangkat lain.
                </p>
            </div>

            @if ($passwordNotice)
                <div role="status" class="rounded-lg border border-emerald-200 bg-primary-soft px-3.5 py-2.5 text-xs font-medium text-primary">
                    {{ $passwordNotice }}
                </div>
            @endif

            <form wire:submit="updatePassword" class="space-y-4">
                <flux:field>
                    <flux:label for="current_password">Kata sandi saat ini <span class="text-red-700">*</span></flux:label>
                    <flux:input id="current_password" type="password" wire:model="current_password" required autocomplete="current-password" />
                    <flux:error name="current_password" />
                </flux:field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label for="new_password">Kata sandi baru <span class="text-red-700">*</span></flux:label>
                        <flux:input id="new_password" type="password" wire:model="new_password" required autocomplete="new-password" placeholder="Minimal 8 karakter" />
                        <flux:error name="new_password" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="new_password_confirmation">Konfirmasi kata sandi baru <span class="text-red-700">*</span></flux:label>
                        <flux:input id="new_password_confirmation" type="password" wire:model="new_password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi baru" />
                    </flux:field>
                </div>

                <button
                    type="submit"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-lg bg-primary px-5 text-xs font-semibold text-white hover:bg-primary-hover sm:min-h-10 sm:w-auto"
                >
                    Perbarui Kata Sandi
                </button>
            </form>
        </section>
    </div>

    <!-- Sesi & Perangkat Aktif -->
    <section class="studio-card space-y-4 p-5 sm:p-6">
        <div class="flex flex-col gap-3 border-b border-hairline pb-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-bold text-ink">Sesi Perangkat Aktif</h2>
                <p class="mt-0.5 text-xs text-ink-muted">
                    Bila Anda pernah masuk di komputer kantor bersama, keluarkan seluruh sesi perangkat lain di bawah ini.
                </p>
            </div>
            <button
                type="button"
                wire:click="logoutOtherSessions"
                wire:confirm="Keluarkan seluruh sesi akun Anda di perangkat lain?"
                class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-red-200 bg-white px-4 text-xs font-semibold text-red-700 hover:bg-red-50 sm:min-h-9"
            >
                Keluarkan Perangkat Lain
            </button>
        </div>

        @if ($sessionNotice)
            <div role="status" class="rounded-lg border border-emerald-200 bg-primary-soft px-3.5 py-2.5 text-xs font-medium text-primary">
                {{ $sessionNotice }}
            </div>
        @endif

        @if (! $isDatabaseSession)
            <p class="rounded-lg border border-hairline bg-mist px-4 py-3 text-xs text-ink-muted">
                Daftar rinci per perangkat tersedia saat <code>SESSION_DRIVER=database</code>. Tombol <strong>Keluarkan Perangkat Lain</strong> tetap berfungsi penuh melalui rotasi <code>session_version</code>.
            </p>
        @elseif ($sessions === [])
            <p class="py-4 text-xs text-ink-muted">Belum ada catatan sesi tambahan.</p>
        @else
            <ul class="divide-y divide-hairline/70">
                @foreach ($sessions as $sess)
                    <li wire:key="sess-{{ $sess['id'] }}" class="flex flex-col gap-1.5 py-3 text-xs sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-semibold text-ink">{{ $sess['ip_address'] }}</span>
                                @if ($sess['is_current'])
                                    <span class="rounded bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">Perangkat ini</span>
                                @endif
                            </div>
                            <p class="mt-0.5 truncate text-ink-muted">{{ $sess['user_agent'] }}</p>
                        </div>
                        <span class="shrink-0 font-mono text-[11px] text-ink-muted">Aktif {{ $sess['last_active'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

