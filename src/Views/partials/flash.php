<?php

declare(strict_types=1);

/**
 * Notifikasi Flash Satu Kali Pakai (Success, Warning, Error, Info).
 * Pesan error/warning memakai role="alert" dan tidak hilang otomatis.
 *
 * @var list<array{type?: string, message?: string, details?: list<string>}>|null $flashMessages
 */

$messages = is_array($flashMessages ?? null) ? $flashMessages : [];
if ($messages === []) {
    return;
}
?>
<div class="flash-stack no-print" aria-label="Notifikasi sistem">
    <?php foreach ($messages as $item): ?>
        <?php
        $rawType = strtolower(trim((string) ($item['type'] ?? 'info')));
        $type = in_array($rawType, ['success', 'warning', 'error', 'info'], true) ? $rawType : 'info';
        $messageText = (string) ($item['message'] ?? '');
        $details = is_array($item['details'] ?? null) ? $item['details'] : [];

        if ($messageText === '' && $details === []) {
            continue;
        }

        $isAlert = in_array($type, ['error', 'warning'], true);
        $ariaRole = $isAlert ? 'alert' : 'status';
        $ariaLive = $isAlert ? 'assertive' : 'polite';
        $iconName = match ($type) {
            'success' => 'check-circle',
            'warning' => 'alert-triangle',
            'error' => 'x-circle',
            default => 'info',
        };
        ?>
        <div
            class="flash flash--<?= e($type) ?>"
            role="<?= e($ariaRole) ?>"
            aria-live="<?= e($ariaLive) ?>"
            data-flash-item
            data-flash-type="<?= e($type) ?>"
            <?= $type === 'success' ? 'data-flash-autodismiss="6000"' : '' ?>
        >
            <div class="flash-content">
                <span class="flash-icon" aria-hidden="true">
                    <?= icon($iconName, 18) ?>
                </span>

                <div class="flash-body">
                    <?php if ($messageText !== ''): ?>
                        <div><?= e($messageText) ?></div>
                    <?php endif; ?>

                    <?php if ($details !== []): ?>
                        <ul class="flash-list">
                            <?php foreach ($details as $detail): ?>
                                <li><?= e((string) $detail) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <button
                type="button"
                class="flash-close"
                data-flash-close
                aria-label="Tutup notifikasi"
            >
                <?= icon('x', 16) ?>
            </button>
        </div>
    <?php endforeach; ?>
</div>
