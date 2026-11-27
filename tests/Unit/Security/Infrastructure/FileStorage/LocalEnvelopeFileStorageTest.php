<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\FileStorage;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Infrastructure\FileStorage\LocalEnvelopeFileStorage;
use PHPUnit\Framework\TestCase;

class LocalEnvelopeFileStorageTest extends TestCase
{
    private string $uploadsDir;
    private LocalEnvelopeFileStorage $storage;

    protected function setUp(): void
    {
        $this->uploadsDir = sys_get_temp_dir() . '/envelope_storage_test_' . uniqid();
        $this->storage = new LocalEnvelopeFileStorage($this->uploadsDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploadsDir . '/signature-envelopes/*/*') ?: [] as $file) {
            unlink($file);
        }

        foreach (glob($this->uploadsDir . '/signature-envelopes/*') ?: [] as $dir) {
            rmdir($dir);
        }

        if (is_dir($this->uploadsDir . '/signature-envelopes')) {
            rmdir($this->uploadsDir . '/signature-envelopes');
        }

        if (is_dir($this->uploadsDir)) {
            rmdir($this->uploadsDir);
        }
    }

    public function testReturnsTheExpectedPaths(): void
    {
        $id = SignatureEnvelopeId::generate();
        $dir = $this->uploadsDir . '/signature-envelopes/' . $id;

        $this->assertSame($dir . '/audit-trail.pdf', $this->storage->auditTrailPath($id));
        $this->assertSame($dir . '/signature-2.tsr', $this->storage->signatureTimestampPath($id, 2));
        $this->assertSame($dir . '/audit-trail.tsr', $this->storage->auditTrailTimestampPath($id));
    }

    public function testWriteCreatesTheDirectory(): void
    {
        $id = SignatureEnvelopeId::generate();
        $path = $this->storage->signatureTimestampPath($id, 1);

        $this->assertDirectoryDoesNotExist(dirname($path));

        $this->storage->write($path, 'contents');

        $this->assertFileExists($path);
        $this->assertSame('contents', file_get_contents($path));
    }
}
