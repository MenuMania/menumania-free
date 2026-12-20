<?php

declare(strict_types=1);

namespace MenuMania\Free\Security;

final class AdminAuthenticator
{
    private string $adminFile;

    public function __construct(string $dataDirectory)
    {
        $this->adminFile = rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'admin.json';
    }

    public function authenticate(string $username, string $password): bool
    {
        if (preg_match('/^[A-Za-z0-9_-]{3,64}$/D', $username) !== 1
            || $password === ''
            || strlen($password) > 4096
            || is_link($this->adminFile)
            || !is_file($this->adminFile)
            || !is_readable($this->adminFile)) {
            return false;
        }

        $size = filesize($this->adminFile);
        if ($size === false || $size < 2 || $size > 16384) {
            return false;
        }

        $contents = file_get_contents($this->adminFile);
        if (!is_string($contents)) {
            return false;
        }

        try {
            $record = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return false;
        }

        if (!is_array($record)
            || ($record['schema_version'] ?? null) !== 1
            || !isset($record['username'], $record['password_hash'])
            || !is_string($record['username'])
            || !is_string($record['password_hash'])
            || $record['password_hash'] === '') {
            return false;
        }

        return hash_equals($record['username'], $username)
            && password_verify($password, $record['password_hash']);
    }
}
