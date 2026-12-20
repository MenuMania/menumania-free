<?php

declare(strict_types=1);

namespace MenuMania\Free\Install;

use InvalidArgumentException;
use RuntimeException;

final class Installer
{
    private string $dataDirectory;
    private string $publicDirectory;

    public function __construct(string $dataDirectory, string $publicDirectory)
    {
        $this->dataDirectory = rtrim($dataDirectory, DIRECTORY_SEPARATOR);
        $this->publicDirectory = rtrim($publicDirectory, DIRECTORY_SEPARATOR);

        if (!$this->isAbsolutePath($this->dataDirectory) || $this->dataDirectory === '') {
            throw new InvalidArgumentException('The data directory must be an absolute path.');
        }
        if (!is_dir($this->publicDirectory)) {
            throw new InvalidArgumentException('The public directory must exist.');
        }
    }

    public static function fromEnvironment(string $projectRoot, string $publicDirectory): self
    {
        $configured = getenv('MENUMANIA_DATA_DIR');
        $dataDirectory = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'var';

        return new self($dataDirectory, $publicDirectory);
    }

    public function ensureDirectory(): string
    {
        $this->assertProspectiveDataPathOutsidePublic();
        if (is_link($this->dataDirectory)) {
            throw new RuntimeException('The data directory must not be a symbolic link.');
        }

        if (!is_dir($this->dataDirectory)) {
            if (!@mkdir($this->dataDirectory, 0700, true) && !is_dir($this->dataDirectory)) {
                throw new RuntimeException('Unable to create the private data directory.');
            }
        }

        $realDataDirectory = realpath($this->dataDirectory);
        $realPublicDirectory = realpath($this->publicDirectory);
        if ($realDataDirectory === false || $realPublicDirectory === false) {
            throw new RuntimeException('Unable to resolve the application directories.');
        }

        $publicPrefix = rtrim($realPublicDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($realDataDirectory === $realPublicDirectory || strpos($realDataDirectory . DIRECTORY_SEPARATOR, $publicPrefix) === 0) {
            throw new RuntimeException('The data directory must be outside the public directory.');
        }

        if (!is_writable($realDataDirectory) || !@chmod($realDataDirectory, 0700)) {
            throw new RuntimeException('The private data directory is not safely writable.');
        }
        $this->ensureWebProtection($realDataDirectory);

        return $realDataDirectory;
    }

    public function isInstalled(): bool
    {
        $directory = $this->ensureDirectory();
        return is_file($directory . DIRECTORY_SEPARATOR . 'admin.json');
    }

    public function install(string $username, string $password): bool
    {
        $this->validateCredentials($username, $password);
        $directory = $this->ensureDirectory();
        $lockPath = $directory . DIRECTORY_SEPARATOR . 'installer.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the installer lock.');
        }

        try {
            if (!@chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to lock the installer.');
            }

            $adminPath = $directory . DIRECTORY_SEPARATOR . 'admin.json';
            if (is_file($adminPath)) {
                return false;
            }

            $record = [
                'schema_version' => 1,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'menu_id' => bin2hex(random_bytes(16)),
                'created_at' => gmdate('c'),
            ];
            $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $temporaryPath = tempnam($directory, '.admin-');
            if ($temporaryPath === false) {
                throw new RuntimeException('Unable to create the temporary admin file.');
            }

            try {
                if (!@chmod($temporaryPath, 0600)) {
                    throw new RuntimeException('Unable to protect the temporary admin file.');
                }
                $written = file_put_contents($temporaryPath, $json, LOCK_EX);
                if ($written !== strlen($json)) {
                    throw new RuntimeException('Unable to write the admin record.');
                }
                if (!@rename($temporaryPath, $adminPath)) {
                    throw new RuntimeException('Unable to atomically create the admin record.');
                }
                if (!@chmod($adminPath, 0600)) {
                    @unlink($adminPath);
                    throw new RuntimeException('Unable to protect the admin record.');
                }
            } finally {
                if (is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }

            return true;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function ensureWebProtection(string $directory): void
    {
        $protectionPath = $directory . DIRECTORY_SEPARATOR . '.htaccess';
        $requiredContent = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";

        if (is_link($protectionPath)) {
            throw new RuntimeException('The data directory web protection file must not be a symbolic link.');
        }
        if (is_file($protectionPath)) {
            $existingContent = file_get_contents($protectionPath);
            if (!is_string($existingContent) || trim($existingContent) !== trim($requiredContent)) {
                throw new RuntimeException('The data directory web protection file must contain only the required deny rules.');
            }
            return;
        }

        $handle = @fopen($protectionPath, 'x');
        if ($handle === false) {
            if (is_file($protectionPath)) {
                $this->ensureWebProtection($directory);
                return;
            }
            throw new RuntimeException('Unable to create the data directory web protection file.');
        }

        try {
            $written = fwrite($handle, $requiredContent);
            if ($written !== strlen($requiredContent) || !fflush($handle)) {
                throw new RuntimeException('Unable to write the data directory web protection file.');
            }
        } finally {
            fclose($handle);
        }

        if (!@chmod($protectionPath, 0644)) {
            @unlink($protectionPath);
            throw new RuntimeException('Unable to protect the data directory web rules.');
        }
    }

    private function assertProspectiveDataPathOutsidePublic(): void
    {
        $realPublicDirectory = realpath($this->publicDirectory);
        if ($realPublicDirectory === false) {
            throw new RuntimeException('Unable to resolve the public directory.');
        }

        $probe = $this->dataDirectory;
        $missingSegments = [];
        while (!file_exists($probe) && !is_link($probe)) {
            $parent = dirname($probe);
            if ($parent === $probe) {
                throw new RuntimeException('Unable to resolve the data directory parent.');
            }
            array_unshift($missingSegments, basename($probe));
            $probe = $parent;
        }

        $realProbe = realpath($probe);
        if ($realProbe === false) {
            throw new RuntimeException('Unable to resolve the data directory parent.');
        }

        $prospectivePath = rtrim($realProbe, DIRECTORY_SEPARATOR);
        if ($prospectivePath === '') {
            $prospectivePath = DIRECTORY_SEPARATOR;
        }
        if ($missingSegments !== []) {
            $prospectivePath .= DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $missingSegments);
        }

        $publicPrefix = rtrim($realPublicDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($prospectivePath === $realPublicDirectory || strpos($prospectivePath . DIRECTORY_SEPARATOR, $publicPrefix) === 0) {
            throw new RuntimeException('The data directory must be outside the public directory.');
        }
    }

    private function validateCredentials(string $username, string $password): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{3,64}$/D', $username) !== 1) {
            throw new InvalidArgumentException('Username must be 3–64 ASCII letters, numbers, underscores or hyphens.');
        }
        if (strlen($password) < 12 || strlen($password) > 4096) {
            throw new InvalidArgumentException('Password must contain at least 12 bytes and no more than 4096 bytes.');
        }
    }

    private function isAbsolutePath(string $path): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return preg_match('/^(?:[A-Za-z]:\\\\|\\\\\\\\)/', $path) === 1;
        }

        return isset($path[0]) && $path[0] === '/';
    }
}
