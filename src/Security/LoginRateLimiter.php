<?php

declare(strict_types=1);

namespace MenuMania\Free\Security;

use RuntimeException;

final class LoginRateLimiter
{
    private string $directory;
    private int $maximumAttempts;
    private int $windowSeconds;

    public function __construct(string $dataDirectory, int $maximumAttempts = 5, int $windowSeconds = 900)
    {
        if ($maximumAttempts < 1 || $maximumAttempts > 100 || $windowSeconds < 60 || $windowSeconds > 86400) {
            throw new RuntimeException('Invalid login rate-limit configuration.');
        }

        $this->directory = rtrim($dataDirectory, DIRECTORY_SEPARATOR);
        $this->maximumAttempts = $maximumAttempts;
        $this->windowSeconds = $windowSeconds;
    }

    public function isAllowed(string $identity, ?int $now = null): bool
    {
        return $this->withRecord($identity, $now, static function (array $record, int $timestamp, int $maximum): bool {
            return count($record['attempts']) < $maximum;
        });
    }

    public function recordFailure(string $identity, ?int $now = null): bool
    {
        return $this->withRecord($identity, $now, function (array $record, int $timestamp, int $maximum, callable $save): bool {
            $attempts = $record['attempts'];
            $attempts[] = $timestamp;
            $attempts = array_slice($attempts, -$maximum);
            $save(['schema_version' => 1, 'attempts' => $attempts]);
            return count($attempts) < $maximum;
        });
    }

    public function reset(string $identity): void
    {
        $this->withRecord($identity, null, static function (array $record, int $timestamp, int $maximum, callable $save): bool {
            $save(['schema_version' => 1, 'attempts' => []]);
            return true;
        });
    }

    private function withRecord(string $identity, ?int $now, callable $operation): bool
    {
        if ($identity === '' || strlen($identity) > 512 || is_link($this->directory) || !is_dir($this->directory) || !is_writable($this->directory)) {
            throw new RuntimeException('Login rate-limit storage is unavailable.');
        }

        $timestamp = $now ?? time();
        $key = hash('sha256', $identity);
        $recordPath = $this->directory . DIRECTORY_SEPARATOR . 'login-limit-' . $key . '.json';
        $lockPath = $this->directory . DIRECTORY_SEPARATOR . 'login-limit-' . $key . '.lock';

        if (is_link($recordPath) || is_link($lockPath)) {
            throw new RuntimeException('Login rate-limit files must not be symbolic links.');
        }

        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open login rate-limit lock.');
        }

        try {
            if (!@chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to lock login rate-limit record.');
            }

            $record = ['schema_version' => 1, 'attempts' => []];
            if (is_file($recordPath)) {
                $size = filesize($recordPath);
                $contents = $size !== false && $size <= 8192 ? file_get_contents($recordPath) : false;
                if (!is_string($contents)) {
                    throw new RuntimeException('Unable to read login rate-limit record.');
                }
                try {
                    $decoded = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
                } catch (\JsonException $exception) {
                    throw new RuntimeException('Login rate-limit record is invalid.');
                }
                if (!is_array($decoded) || ($decoded['schema_version'] ?? null) !== 1 || !isset($decoded['attempts']) || !is_array($decoded['attempts'])) {
                    throw new RuntimeException('Login rate-limit record is invalid.');
                }
                foreach ($decoded['attempts'] as $attempt) {
                    if (!is_int($attempt) || $attempt < 0) {
                        throw new RuntimeException('Login rate-limit record is invalid.');
                    }
                }
                $record['attempts'] = array_values(array_filter(
                    $decoded['attempts'],
                    function (int $attempt) use ($timestamp): bool {
                        return $attempt > $timestamp - $this->windowSeconds && $attempt <= $timestamp + 60;
                    }
                ));
            }

            $save = function (array $next) use ($recordPath): void {
                $temporaryPath = tempnam($this->directory, '.login-limit-');
                if ($temporaryPath === false) {
                    throw new RuntimeException('Unable to create login rate-limit temporary file.');
                }
                try {
                    if (!@chmod($temporaryPath, 0600)) {
                        throw new RuntimeException('Unable to protect login rate-limit temporary file.');
                    }
                    $json = json_encode($next, JSON_THROW_ON_ERROR) . "\n";
                    if (file_put_contents($temporaryPath, $json, LOCK_EX) !== strlen($json) || !@rename($temporaryPath, $recordPath) || !@chmod($recordPath, 0600)) {
                        throw new RuntimeException('Unable to persist login rate-limit record.');
                    }
                } finally {
                    if (is_file($temporaryPath)) {
                        @unlink($temporaryPath);
                    }
                }
            };

            return (bool) $operation($record, $timestamp, $this->maximumAttempts, $save);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
