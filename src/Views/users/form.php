<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Role;
use Venom\AldoInventoryManagement\Models\User;

/**
 * Form Tambah / Ubah Pengguna (Khusus Admin).
 *
 * @var string $mode
 * @var User|null $user
 * @var list<Role> $roles
 * @var string $formAction
 * @var string $formMethod
 * @var bool $isSelf
 */

$isEdit = ($mode ?? 'create') === 'edit' && $user !== null;
$resolvedMethod = strtoupper((string) ($formMethod ?? ($isEdit ? 'PUT' : 'POST')));
$selfEdit = ($isSelf ?? false) === true;

$namaValue = old('nama_lengkap', $user?->namaLengkap ?? '');
$usernameValue = old('username', $user?->username ?? '');
$emailValue = old('email', $user?->email ?? '');
$selectedRoleId = (string) old_raw('role_id', $user !== null ? (string) $user->roleId : '');
$rawIsActive = old_raw('is_active', $user !== null ? ($user->isActive ? '1' : '0') : '1');
$isActiveChecked = in_array(strtolower(trim((string) $rawIsActive)), ['1', 'true', 'yes', 'on', 'aktif'], true);
if ($selfEdit) {
    $isActiveChecked = true;
}

$namaError = field_error('nama_lengkap');
$usernameError = field_error('username');
$emailError = field_error('email');
$roleError = field_error('role_id');
$passwordError = field_error('password');
$passwordConfirmError = field_error('password_confirmation');
$isActiveError = field_error('is_active');
?>
<div class="page-toolbar">
    <a href="<?= e(route('users.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Pengguna</span>
    </a>
</div>

<section class="card" aria-labelledby="user-form-heading">
    <div class="card-header">
        <div>
            <h2 id="user-form-heading" class="card-title">
                <?= e($isEdit ? 'Ubah Data Pengguna' : 'Tambah Pengguna Baru') ?>
            </h2>
            <p class="card-subtitle">
                <?php if ($isEdit): ?>
                    Perbarui profil, peran akses, atau kata sandi untuk akun <strong class="font-mono">@<?= e($user->username) ?></strong>.
                <?php else: ?>
                    Buat akun pengguna internal baru untuk peran Admin, Staff Gudang, atau Pimpinan.
                <?php endif; ?>
            </p>
        </div>
    </div>

    <form method="POST" action="<?= e($formAction) ?>" class="stack-form" novalidate>
        <?= csrf_field() ?>
        <?php if ($resolvedMethod !== 'POST'): ?>
            <?= method_field($resolvedMethod) ?>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label for="user-nama" class="form-label">
                    Nama Lengkap<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="user-nama"
                    type="text"
                    name="nama_lengkap"
                    value="<?= $namaValue ?>"
                    maxlength="150"
                    required
                    class="form-control<?= $namaError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: Budi Santoso"
                    <?= $namaError !== null ? 'aria-invalid="true" aria-describedby="user-nama-error"' : '' ?>
                >
                <?php if ($namaError !== null): ?>
                    <p id="user-nama-error" class="field-error"><?= e($namaError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="user-username" class="form-label">
                    Username<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="user-username"
                    type="text"
                    name="username"
                    value="<?= $usernameValue ?>"
                    minlength="3"
                    maxlength="60"
                    required
                    autocomplete="off"
                    class="form-control<?= $usernameError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: budi.santoso"
                    <?= $usernameError !== null ? 'aria-invalid="true" aria-describedby="user-username-error"' : '' ?>
                >
                <span class="form-hint">3–60 karakter: huruf kecil, angka, titik, garis bawah, atau tanda hubung.</span>
                <?php if ($usernameError !== null): ?>
                    <p id="user-username-error" class="field-error"><?= e($usernameError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="user-email" class="form-label">
                    Alamat Email<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="user-email"
                    type="email"
                    name="email"
                    value="<?= $emailValue ?>"
                    maxlength="150"
                    required
                    class="form-control<?= $emailError !== null ? ' is-invalid' : '' ?>"
                    placeholder="contoh: budi@inventaris.local"
                    <?= $emailError !== null ? 'aria-invalid="true" aria-describedby="user-email-error"' : '' ?>
                >
                <?php if ($emailError !== null): ?>
                    <p id="user-email-error" class="field-error"><?= e($emailError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="user-role" class="form-label">
                    Peran Pengguna<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <select
                    id="user-role"
                    name="role_id"
                    required
                    class="form-control<?= $roleError !== null ? ' is-invalid' : '' ?>"
                    <?= $roleError !== null ? 'aria-invalid="true" aria-describedby="user-role-error"' : '' ?>
                >
                    <option value="">— Pilih Peran —</option>
                    <?php foreach ($roles as $role): ?>
                        <option
                            value="<?= e((string) $role->id) ?>"
                            <?= $selectedRoleId === (string) $role->id ? 'selected' : '' ?>
                        >
                            <?= e($role->namaRole) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($selfEdit): ?>
                    <span class="form-hint">Anda sedang mengubah akun sendiri; perubahan peran dapat memengaruhi akses Anda saat ini.</span>
                <?php endif; ?>
                <?php if ($roleError !== null): ?>
                    <p id="user-role-error" class="field-error"><?= e($roleError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="user-password" class="form-label">
                    Kata Sandi<?php if (!$isEdit): ?><span class="required-mark" aria-hidden="true">*</span><?php endif; ?>
                </label>
                <div class="input-group">
                    <input
                        id="user-password"
                        type="password"
                        name="password"
                        value=""
                        minlength="8"
                        <?= $isEdit ? '' : 'required' ?>
                        autocomplete="new-password"
                        class="form-control form-control--with-toggle<?= $passwordError !== null ? ' is-invalid' : '' ?>"
                        placeholder="<?= e($isEdit ? 'Kosongkan jika tidak mengubah kata sandi' : 'Minimal 8 karakter') ?>"
                        <?= $passwordError !== null ? 'aria-invalid="true" aria-describedby="user-password-error"' : '' ?>
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-password-toggle
                        data-password-target="user-password"
                        aria-label="Tampilkan kata sandi"
                        aria-pressed="false"
                    >
                        <span data-icon-eye><?= icon('eye', 16) ?></span>
                        <span data-icon-eye-off hidden><?= icon('eye-off', 16) ?></span>
                    </button>
                </div>
                <span class="form-hint">
                    <?= e($isEdit
                        ? 'Kosongkan jika tidak mengubah kata sandi (minimal 8 karakter jika diisi).'
                        : 'Minimal 8 karakter.') ?>
                </span>
                <?php if ($passwordError !== null): ?>
                    <p id="user-password-error" class="field-error"><?= e($passwordError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="user-password-confirmation" class="form-label">
                    Konfirmasi Kata Sandi<?php if (!$isEdit): ?><span class="required-mark" aria-hidden="true">*</span><?php endif; ?>
                </label>
                <div class="input-group">
                    <input
                        id="user-password-confirmation"
                        type="password"
                        name="password_confirmation"
                        value=""
                        minlength="8"
                        <?= $isEdit ? '' : 'required' ?>
                        autocomplete="new-password"
                        class="form-control form-control--with-toggle<?= $passwordConfirmError !== null ? ' is-invalid' : '' ?>"
                        placeholder="<?= e($isEdit ? 'Ulangi jika mengganti kata sandi' : 'Ulangi kata sandi') ?>"
                        <?= $passwordConfirmError !== null ? 'aria-invalid="true" aria-describedby="user-password-confirmation-error"' : '' ?>
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-password-toggle
                        data-password-target="user-password-confirmation"
                        aria-label="Tampilkan kata sandi"
                        aria-pressed="false"
                    >
                        <span data-icon-eye><?= icon('eye', 16) ?></span>
                        <span data-icon-eye-off hidden><?= icon('eye-off', 16) ?></span>
                    </button>
                </div>
                <span class="form-hint">
                    <?= e($isEdit ? 'Isi hanya jika Anda mengganti kata sandi.' : 'Pastikan sama dengan kolom kata sandi.') ?>
                </span>
                <?php if ($passwordConfirmError !== null): ?>
                    <p id="user-password-confirmation-error" class="field-error"><?= e($passwordConfirmError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <span class="form-label">Status Akun</span>
                <?php if ($selfEdit): ?>
                    <input type="hidden" name="is_active" value="1">
                    <div class="status-radio-group">
                        <label class="status-radio-option">
                            <input type="radio" checked disabled>
                            <span>Aktif</span>
                        </label>
                        <label class="status-radio-option is-disabled" title="Anda tidak dapat menonaktifkan akun sendiri">
                            <input type="radio" disabled>
                            <span>Nonaktif</span>
                        </label>
                    </div>
                    <span class="form-hint">Anda tidak dapat menonaktifkan akun sendiri.</span>
                <?php else: ?>
                    <div class="status-radio-group">
                        <label class="status-radio-option">
                            <input
                                type="radio"
                                name="is_active"
                                value="1"
                                <?= $isActiveChecked ? 'checked' : '' ?>
                            >
                            <span>Aktif</span>
                        </label>
                        <label class="status-radio-option">
                            <input
                                type="radio"
                                name="is_active"
                                value="0"
                                <?= !$isActiveChecked ? 'checked' : '' ?>
                            >
                            <span>Nonaktif</span>
                        </label>
                    </div>
                    <span class="form-hint">Akun nonaktif tidak dapat masuk ke sistem tanpa menghapus riwayat transaksi.</span>
                <?php endif; ?>
                <?php if ($isActiveError !== null): ?>
                    <p class="field-error"><?= e($isActiveError) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= e(route('users.index')) ?>" class="btn btn--outline">Batal</a>
            <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                <?= icon('check', 16) ?>
                <span><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Pengguna') ?></span>
            </button>
        </div>
    </form>
</section>
