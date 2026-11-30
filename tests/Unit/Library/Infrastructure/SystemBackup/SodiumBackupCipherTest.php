<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Infrastructure\SystemBackup\SodiumBackupCipher;
use PHPUnit\Framework\TestCase;

class SodiumBackupCipherTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = SystemBackupTemporaryDirectory::create();
    }

    protected function tearDown(): void
    {
        SystemBackupTemporaryDirectory::remove($this->directory);
    }

    public static function key(): string
    {
        return base64_encode(str_repeat('k', 32));
    }

    public function testRoundTripOfAMultiBlockFile(): void
    {
        $contents = random_bytes(65536 * 3 + 123);
        file_put_contents($this->directory . '/plain', $contents);

        $cipher = new SodiumBackupCipher(self::key());
        $cipher->encrypt($this->directory . '/plain', $this->directory . '/encrypted');

        $encrypted = (string) file_get_contents($this->directory . '/encrypted');

        $this->assertNotSame($contents, $encrypted);
        $this->assertStringNotContainsString(substr($contents, 0, 64), $encrypted);

        $cipher->decrypt($this->directory . '/encrypted', $this->directory . '/decrypted');

        $this->assertSame($contents, file_get_contents($this->directory . '/decrypted'));
    }

    public function testDecryptedFileIsOnlyReadableByItsOwner(): void
    {
        file_put_contents($this->directory . '/plain', 'secret');
        file_put_contents($this->directory . '/decrypted', '');
        chmod($this->directory . '/decrypted', 0o644);

        $cipher = new SodiumBackupCipher(self::key());
        $cipher->encrypt($this->directory . '/plain', $this->directory . '/encrypted');
        $cipher->decrypt($this->directory . '/encrypted', $this->directory . '/decrypted');

        clearstatcache();

        $this->assertSame('secret', file_get_contents($this->directory . '/decrypted'));
        $this->assertSame(0o600, fileperms($this->directory . '/decrypted') & 0o777);
    }

    public function testRoundTripOfAnEmptyFile(): void
    {
        file_put_contents($this->directory . '/plain', '');

        $cipher = new SodiumBackupCipher(self::key());
        $cipher->encrypt($this->directory . '/plain', $this->directory . '/encrypted');
        $cipher->decrypt($this->directory . '/encrypted', $this->directory . '/decrypted');

        $this->assertSame('', file_get_contents($this->directory . '/decrypted'));
    }

    public function testWrongKey(): void
    {
        file_put_contents($this->directory . '/plain', 'secret');

        (new SodiumBackupCipher(self::key()))->encrypt($this->directory . '/plain', $this->directory . '/encrypted');

        try {
            (new SodiumBackupCipher(base64_encode(str_repeat('x', 32))))->decrypt($this->directory . '/encrypted', $this->directory . '/decrypted');
            $this->fail('Decrypting with another key must fail');
        } catch (SystemBackupException) {
            $this->assertFileDoesNotExist($this->directory . '/decrypted');
        }
    }

    public function testEmptyKey(): void
    {
        file_put_contents($this->directory . '/plain', 'secret');

        $this->expectException(SystemBackupException::class);

        (new SodiumBackupCipher(''))->encrypt($this->directory . '/plain', $this->directory . '/encrypted');
    }

    public function testKeyOfAnotherLength(): void
    {
        file_put_contents($this->directory . '/plain', 'secret');

        $this->expectException(SystemBackupException::class);

        (new SodiumBackupCipher(base64_encode(str_repeat('k', 16))))->encrypt($this->directory . '/plain', $this->directory . '/encrypted');
    }

    public function testTruncatedFile(): void
    {
        file_put_contents($this->directory . '/plain', random_bytes(65536 * 2 + 10));

        $cipher = new SodiumBackupCipher(self::key());
        $cipher->encrypt($this->directory . '/plain', $this->directory . '/encrypted');

        $encrypted = (string) file_get_contents($this->directory . '/encrypted');
        file_put_contents($this->directory . '/truncated', substr($encrypted, 0, 24 + 65536 + 17));

        try {
            $cipher->decrypt($this->directory . '/truncated', $this->directory . '/decrypted');
            $this->fail('Decrypting a truncated file must fail');
        } catch (SystemBackupException) {
            $this->assertFileDoesNotExist($this->directory . '/decrypted');
        }
    }

    public function testTamperedFile(): void
    {
        file_put_contents($this->directory . '/plain', 'secret contents');

        $cipher = new SodiumBackupCipher(self::key());
        $cipher->encrypt($this->directory . '/plain', $this->directory . '/encrypted');

        $encrypted = (string) file_get_contents($this->directory . '/encrypted');
        $encrypted[30] = chr(ord($encrypted[30]) ^ 1);
        file_put_contents($this->directory . '/encrypted', $encrypted);

        $this->expectException(SystemBackupException::class);

        $cipher->decrypt($this->directory . '/encrypted', $this->directory . '/decrypted');
    }
}
