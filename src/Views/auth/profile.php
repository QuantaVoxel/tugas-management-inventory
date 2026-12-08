<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Models\User;

/**
 * Halaman Profil Saya & Ubah Kata Sandi Sendiri.
 *
 * @var User $user
 */

$currentPasswordError = field_error('current_password');
$newPasswordError = field_error('new_password');
$confirmPasswordError = field_error('new_password_confirmation');

$roleLabel = $user->roleNama !== '' ? $user->roleNama : AuthConfig::roleLabel($user->roleKode);
$roleBadgeClass = match ($user->roleKode) {
    AuthConfig::ROLE_ADMIN => 'badge--dark',
    AuthConfig::ROLE_STAFF_GUDANG => 'badge--positive',
    AuthConfig::ROLE_PIMPINAN => 'badge--info',
    default => 'badge--neutral',
};

$parts = preg_split('/\s+/', trim($user->namaLengkap)) ?: [];
$initials = '';
foreach (array_slice($parts, 0, 2) as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    }
}
if ($initials === '') {
    $initials = 'U';
}

$formattedLastLogin = 'Belum pernah login';
if ($user->lastLoginAt !== null && trim($user->lastLoginAt) !== '') {
    try {
        $dt = new DateTimeImmutable($user->lastLoginAt);
        $formattedLastLogin = $dt->format('d M Y, H:i');
    } catch (Throwable) {
        $formattedLastLogin = $user->lastLoginAt;
    }
}
?>
<div class="profile-grid">
    <section class="card" aria-labelledby="profile-info-heading">
        <div class="card-header">
            <div>
                <h2 id="profile-info-heading" class="card-title">Informasi Akun Aktif</h2>
                <p class="card-subtitle">Ringkasan identitas dan peran akses Anda di sistem.</p>
            </div>
        </div>

        <div class="profile-identity">
            <div class="profile-avatar-lg" aria-hidden="true"><?= e($initials) ?></div>
            <div class="profile-identity-meta">
                <h3 class="profile-identity-name"><?= e($user->namaLengkap) ?></h3>
                <div class="profile-identity-sub">
                    <span>@<?= e($user->username) ?></span>
                    <span class="badge <?= e($roleBadgeClass) ?>">
                        <?= icon('shield', 12) ?>
                        <span><?= e($roleLabel) ?></span>
                    </span>
                </div>
            </div>
        </div>

        <dl class="detail-list">
            <div class="detail-row">
                <dt class="detail-label">Nama Lengkap</dt>
                <dd class="detail-value"><?= e($user->namaLengkap) ?></dd>
            </div>
            <div class="detail-row">
                <dt class="detail-label">Username</dt>
                <dd class="detail-value font-mono"><?= e($user->username) ?></dd>
            </div>
            <div class="detail-row">
                <dt class="detail-label">Email</dt>
                <dd class="detail-value"><?= e($user->email) ?></dd>
            </div>
            <div class="detail-row">
                <dt class="detail-label">Peran Akses</dt>
                <dd class="detail-value">
                    <span class="badge <?= e($roleBadgeClass) ?>">
                        <?= icon('shield', 12) ?>
                        <span><?= e($roleLabel) ?></span>
                    </span>
                </dd>
            </div>
            <div class="detail-row">
                <dt class="detail-label">Status Akun</dt>
                <dd class="detail-value">
                    <?php if ($user->isActive): ?>
                        <span class="badge badge--positive">
                            <span aria-hidden="true">●</span>
                            <span>Aktif</span>
                        </span>
                    <?php else: ?>
                        <span class="badge badge--neutral">
                            <span aria-hidden="true">✕</span>
                            <span>Nonaktif</span>
                        </span>
                    <?php endif; ?>
                </dd>
            </div>
            <div class="detail-row">
                <dt class="detail-label">Waktu Login Terakhir</dt>
                <dd class="detail-value tabular-nums"><?= e($formattedLastLogin) ?></dd>
            </div>
        </dl>

        <div class="profile-note">
            <?= icon('info', 16) ?>
            <span>Data profil dan peran dikelola oleh Admin. Anda dapat memperbarui kata sandi akun sendiri melalui formulir di samping.</span>
        </div>
    </section>

    <section class="card" aria-labelledby="change-password-heading">
        <div class="card-header">
            <div>
                <h2 id="change-password-heading" class="card-title">Ubah Kata Sandi</h2>
                <p class="card-subtitle">Gunakan kata sandi kuat minimal 8 karakter untuk menjaga keamanan akun.</p>
            </div>
        </div>

        <form
            method="POST"
            action="<?= e(route('profile.password')) ?>"
            class="stack-form"
            novalidate
        >
            <?= csrf_field() ?>
            <?= method_field('PUT') ?>

            <div class="form-group">
                <label for="profile-current-password" class="form-label">
                    Kata Sandi Lama<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <div class="input-group">
                    <input
                        id="profile-current-password"
                        type="password"
                        name="current_password"
                        value=""
                        class="form-control form-control--with-toggle<?= $currentPasswordError !== null ? ' is-invalid' : '' ?>"
                        autocomplete="current-password"
                        required
                        placeholder="Masukkan kata sandi saat ini"
                        <?= $currentPasswordError !== null ? 'aria-invalid="true" aria-describedby="profile-current-password-error"' : '' ?>
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-password-toggle
                        data-password-target="profile-current-password"
                        aria-label="Tampilkan kata sandi"
                        aria-pressed="false"
                    >
                        <span data-icon-eye><?= icon('eye', 16) ?></span>
                        <span data-icon-eye-off hidden><?= icon('eye-off', 16) ?></span>
                    </button>
                </div>
                <?php if ($currentPasswordError !== null): ?>
                    <p id="profile-current-password-error" class="field-error"><?= e($currentPasswordError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="profile-new-password" class="form-label">
                    Kata Sandi Baru<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <div class="input-group">
                    <input
                        id="profile-new-password"
                        type="password"
                        name="new_password"
                        value=""
                        minlength="8"
                        class="form-control form-control--with-toggle<?= $newPasswordError !== null ? ' is-invalid' : '' ?>"
                        autocomplete="new-password"
                        required
                        placeholder="Minimal 8 karakter"
                        <?= $newPasswordError !== null ? 'aria-invalid="true" aria-describedby="profile-new-password-error"' : '' ?>
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-password-toggle
                        data-password-target="profile-new-password"
                        aria-label="Tampilkan kata sandi"
                        aria-pressed="false"
                    >
                        <span data-icon-eye><?= icon('eye', 16) ?></span>
                        <span data-icon-eye-off hidden><?= icon('eye-off', 16) ?></span>
                    </button>
                </div>
                <span class="form-hint">Minimal 8 karakter dan berbeda dari kata sandi lama.</span>
                <?php if ($newPasswordError !== null): ?>
                    <p id="profile-new-password-error" class="field-error"><?= e($newPasswordError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="profile-confirm-password" class="form-label">
                    Konfirmasi Kata Sandi Baru<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <div class="input-group">
                    <input
                        id="profile-confirm-password"
                        type="password"
                        name="new_password_confirmation"
                        value=""
                        minlength="8"
                        class="form-control form-control--with-toggle<?= $confirmPasswordError !== null ? ' is-invalid' : '' ?>"
                        autocomplete="new-password"
                        required
                        placeholder="Ulangi kata sandi baru"
                        <?= $confirmPasswordError !== null ? 'aria-invalid="true" aria-describedby="profile-confirm-password-error"' : '' ?>
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-password-toggle
                        data-password-target="profile-confirm-password"
                        aria-label="Tampilkan kata sandi"
                        aria-pressed="false"
                    >
                        <span data-icon-eye><?= icon('eye', 16) ?></span>
                        <span data-icon-eye-off hidden><?= icon('eye-off', 16) ?></span>
                    </button>
                </div>
                <?php if ($confirmPasswordError !== null): ?>
                    <p id="profile-confirm-password-error" class="field-error"><?= e($confirmPasswordError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                    <?= icon('lock', 16) ?>
                    <span>Simpan Kata Sandi Baru</span>
                </button>
            </div>
        </form>
    </section>
</div>
