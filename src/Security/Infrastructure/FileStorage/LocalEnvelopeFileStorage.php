<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\FileStorage;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;

class LocalEnvelopeFileStorage implements EnvelopeFileStorage
{
    public function __construct(private string $uploadsDir) {}

    public function auditTrailPath(SignatureEnvelopeId $id): string
    {
        return $this->directory($id) . '/audit-trail.pdf';
    }

    public function signatureTimestampPath(SignatureEnvelopeId $id, int $position): string
    {
        return $this->directory($id) . '/signature-' . $position . '.tsr';
    }

    public function auditTrailTimestampPath(SignatureEnvelopeId $id): string
    {
        return $this->directory($id) . '/audit-trail.tsr';
    }

    public function write(string $path, string $contents): void
    {
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (false === file_put_contents($path, $contents)) {
            throw new \RuntimeException(sprintf('No se pudo escribir el fichero "%s".', $path));
        }
    }

    private function directory(SignatureEnvelopeId $id): string
    {
        return $this->uploadsDir . '/signature-envelopes/' . (string) $id;
    }
}
