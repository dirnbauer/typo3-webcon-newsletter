<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\Process\Process;

/** The local installation owns the upload transport. Only the missing public crops go to stdin. */
class ProofImagePublisher
{
    /** @param array<string, string> $files SHA-256 filename => bytes */
    public function publish(array $files): bool
    {
        $path = (string)getenv('WEBCON_NEWSLETTER_PROOF_UPLOADER');
        if (!str_starts_with($path, '/') || !is_file($path) || !is_executable($path)) {
            return false;
        }
        $input = json_encode(array_map(base64_encode(...), $files), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $process = new Process([$path], input: $input, timeout: 30);
        $process->disableOutput();

        return $process->run() === 0;
    }
}
