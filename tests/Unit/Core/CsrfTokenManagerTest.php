<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Logger;
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Pengujian unit untuk CsrfTokenManager, FlashMessage PRG, dan redaksi Logger.
 */
final class CsrfTokenManagerTest extends TestCase
{
    private SessionManager $session;
    private CsrfTokenManager $csrf;

    protected function setUp(): void
    {
        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $this->csrf = new CsrfTokenManager($this->session);
    }

    public function testGeneratesCryptographic64CharHexTokenAndPersistsInSession(): void
    {
        $token1 = $this->csrf->token();
        $token2 = $this->csrf->token();

        self::assertSame(64, strlen($token1));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token1);
        self::assertSame($token1, $token2);
    }

    public function testVerifyAcceptsExactTokenAndRejectsMismatches(): void
    {
        // Sebelum token ada di sesi, verifikasi wajib gagal
        self::assertFalse($this->csrf->verify('anything'));

        $token = $this->csrf->token();

        self::assertTrue($this->csrf->verify($token));
        self::assertFalse($this->csrf->verify(null));
        self::assertFalse($this->csrf->verify(''));
        self::assertFalse($this->csrf->verify($token . '0'));
        self::assertFalse($this->csrf->verify(str_repeat('a', 64)));
    }

    public function testRotateReplacesPreviousTokenAndInvalidatesOldOne(): void
    {
        $oldToken = $this->csrf->token();
        $newToken = $this->csrf->rotate();

        self::assertNotSame($oldToken, $newToken);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $newToken);
        self::assertFalse($this->csrf->verify($oldToken));
        self::assertTrue($this->csrf->verify($newToken));
    }

    public function testFlashMessageConsumesOnceAndStripsSensitiveOldInputs(): void
    {
        $flash = new FlashMessage($this->session);
        $flash->success('Transaksi barang masuk berhasil disimpan.');
        $flash->withInput([
            'kode_barang' => 'ATK-001',
            'password' => 'Rahasia123!',
            'current_password' => 'Lama123!',
            '_token' => 'secret-csrf',
        ], [
            'kode_barang' => ['SKU sudah digunakan.'],
        ]);

        $consumed = $flash->consume();
        self::assertCount(1, $consumed['messages']);
        self::assertSame('success', $consumed['messages'][0]['type']);
        self::assertSame('ATK-001', $consumed['old']['kode_barang']);
        self::assertArrayNotHasKey('password', $consumed['old']);
        self::assertArrayNotHasKey('current_password', $consumed['old']);
        self::assertArrayNotHasKey('_token', $consumed['old']);
        self::assertSame(['SKU sudah digunakan.'], $consumed['errors']['kode_barang']);

        // Simulasikan request berikutnya setelah redirect/refresh
        $flash->resetRequestCache();
        $secondConsume = $flash->consume();
        self::assertSame([], $secondConsume['messages']);
        self::assertSame([], $secondConsume['old']);
        self::assertSame([], $secondConsume['errors']);
    }

    public function testLoggerRedactsSensitiveKeysAndInlineCredentials(): void
    {
        $redacted = Logger::redactContext([
            'username' => 'admin',
            'password' => 'SuperSecret123',
            '_token' => 'abcdef123456',
            'db_dsn' => 'pgsql://postgres:MyDbPass@127.0.0.1:5432/aldo_inventory',
            'nested' => [
                'authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig',
            ],
        ]);

        self::assertSame('admin', $redacted['username']);
        self::assertSame('[REDACTED]', $redacted['password']);
        self::assertSame('[REDACTED]', $redacted['_token']);
        self::assertSame('[REDACTED]', $redacted['db_dsn']);
        self::assertSame('[REDACTED]', $redacted['nested']['authorization']);

        $redactedText = Logger::redactString('Gagal konek pgsql://postgres:SecretPass@localhost:5432/db password=abc');
        self::assertStringNotContainsString('SecretPass', $redactedText);
        self::assertStringNotContainsString('=abc', $redactedText);
        self::assertStringContainsString('[REDACTED]', $redactedText);
    }
}
