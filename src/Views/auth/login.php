<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Services\AuthService;

/**
 * Halaman Login (2 Panel Responsif via layouts/auth.php).
 */

$identifierError = field_error('identifier');
$passwordError = field_error('password');
$isGenericLoginFailure = $identifierError === AuthService::GENERIC_LOGIN_ERROR;
$showIdentifierFieldError = $identifierError !== null && !$isGenericLoginFailure;
?>
<header>
    <h2 class="auth-form-title">Masuk ke Sistem</h2>
    <p class="auth-form-subtitle">Silakan masuk menggunakan akun internal yang terdaftar.</p>
</header>

<form
    method="POST"
    action="<?= e(route('auth.attempt')) ?>"
    class="stack-form auth-login-form"
    novalidate
>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="login-identifier" class="form-label">
            Username atau Email<span class="required-mark" aria-hidden="true">*</span>
        </label>
        <input
            id="login-identifier"
            type="text"
            name="identifier"
            value="<?= old('identifier') ?>"
            class="form-control<?= $showIdentifierFieldError ? ' is-invalid' : '' ?>"
            autocomplete="username"
            autofocus
            required
            placeholder="contoh: admin atau admin@inventaris.local"
            <?= $showIdentifierFieldError ? 'aria-invalid="true" aria-describedby="login-identifier-error"' : '' ?>
        >
        <?php if ($showIdentifierFieldError): ?>
            <p id="login-identifier-error" class="field-error"><?= e($identifierError) ?></p>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="login-password" class="form-label">
            Kata Sandi<span class="required-mark" aria-hidden="true">*</span>
        </label>
        <div class="input-group">
            <input
                id="login-password"
                type="password"
                name="password"
                value=""
                class="form-control form-control--with-toggle<?= $passwordError !== null ? ' is-invalid' : '' ?>"
                autocomplete="current-password"
                required
                placeholder="Masukkan kata sandi"
                <?= $passwordError !== null ? 'aria-invalid="true" aria-describedby="login-password-error"' : '' ?>
            >
            <button
                type="button"
                class="password-toggle"
                data-password-toggle
                data-password-target="login-password"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                title="Lihat atau sembunyikan kata sandi"
            >
                <span data-icon-eye><?= icon('eye', 18) ?></span>
                <span data-icon-eye-off hidden><?= icon('eye-off', 18) ?></span>
            </button>
        </div>
        <?php if ($passwordError !== null): ?>
            <p id="login-password-error" class="field-error"><?= e($passwordError) ?></p>
        <?php endif; ?>
    </div>

    <button
        type="submit"
        class="btn btn--dark btn--auth-submit"
        data-loading-text="Memeriksa kredensial..."
    >
        <span>Masuk ke Dashboard</span>
        <?= icon('chevron-right', 16) ?>
    </button>
</form>

<p class="auth-footer-note">
    Lupa kata sandi atau memerlukan akses akun? Hubungi Admin sistem.
</p>
