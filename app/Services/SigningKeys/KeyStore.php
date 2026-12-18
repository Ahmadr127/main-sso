<?php

namespace App\Services\SigningKeys;

use Illuminate\Support\Str;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;
use RuntimeException;

/**
 * Abstraksi penyimpanan file signing key OAuth2 (Passport).
 * Private key tidak pernah disimpan di database.
 */
class KeyStore
{
    public function __construct(protected ?string $directory = null)
    {
        $this->directory = rtrim($directory ?: config('sso.key_path', storage_path()), '/\\');
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function privatePath(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'oauth-private.key';
    }

    public function publicPath(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'oauth-public.key';
    }

    public function exists(): bool
    {
        return is_file($this->privatePath()) && filesize($this->privatePath()) > 0
            && is_file($this->publicPath()) && filesize($this->publicPath()) > 0;
    }

    public function readPrivate(): string
    {
        $content = @file_get_contents($this->privatePath());

        if ($content === false) {
            throw new RuntimeException('Private key tidak dapat dibaca.');
        }

        return $content;
    }

    public function readPublic(): string
    {
        $content = @file_get_contents($this->publicPath());

        if ($content === false) {
            throw new RuntimeException('Public key tidak dapat dibaca.');
        }

        return $content;
    }

    /**
     * Generate pasangan RSA key baru (format sama dengan passport:keys).
     *
     * @return array{0: string, 1: string} [privatePem, publicPem]
     */
    public function generateKeyPair(int $bits): array
    {
        if ($bits < 2048) {
            throw new RuntimeException('Panjang RSA key minimal 2048 bit.');
        }

        $key = RSA::createKey($bits);

        return [(string) $key, (string) $key->getPublicKey()];
    }

    public function verifyPair(string $privatePem, string $publicPem): bool
    {
        try {
            $private = PublicKeyLoader::loadPrivateKey($privatePem);
            $public = PublicKeyLoader::loadPublicKey($publicPem);

            if (! $private instanceof RSA\PrivateKey || ! $public instanceof RSA\PublicKey) {
                return false;
            }

            $challenge = random_bytes(32);
            $signature = $private->withPadding(RSA::SIGNATURE_PKCS1)->withHash('sha256')->sign($challenge);

            return $public->withPadding(RSA::SIGNATURE_PKCS1)->withHash('sha256')->verify($challenge, $signature);
        } catch (\Throwable) {
            return false;
        }
    }

    public function keyLength(string $publicPem): int
    {
        $public = PublicKeyLoader::loadPublicKey($publicPem);

        if (! $public instanceof RSA\PublicKey) {
            throw new RuntimeException('Public key bukan RSA key yang valid.');
        }

        return $public->getLength();
    }

    /**
     * Tulis pasangan key secara atomik: file sementara → verifikasi → rename.
     * Bila salah satu langkah gagal, file key lama tidak berubah.
     */
    public function writeAtomically(string $privatePem, string $publicPem): void
    {
        if (! $this->verifyPair($privatePem, $publicPem)) {
            throw new RuntimeException('Verifikasi pasangan key gagal; file key lama tidak diubah.');
        }

        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0755, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('Direktori penyimpanan key tidak dapat dibuat.');
        }

        $suffix = '.tmp.'.Str::lower(Str::random(10));
        $tmpPrivate = $this->privatePath().$suffix;
        $tmpPublic = $this->publicPath().$suffix;

        $oldPrivate = is_file($this->privatePath()) ? file_get_contents($this->privatePath()) : null;
        $oldPublic = is_file($this->publicPath()) ? file_get_contents($this->publicPath()) : null;

        try {
            if (file_put_contents($tmpPrivate, $privatePem, LOCK_EX) === false) {
                throw new RuntimeException('Gagal menulis file sementara private key.');
            }

            if (file_put_contents($tmpPublic, $publicPem, LOCK_EX) === false) {
                throw new RuntimeException('Gagal menulis file sementara public key.');
            }

            if (! windows_os()) {
                @chmod($tmpPrivate, 0600);
                @chmod($tmpPublic, 0660);
            }

            if (! $this->verifyPair(file_get_contents($tmpPrivate), file_get_contents($tmpPublic))) {
                throw new RuntimeException('Verifikasi file key sementara gagal.');
            }

            if (! $this->replaceFile($tmpPrivate, $this->privatePath())) {
                throw new RuntimeException('Gagal memindahkan private key ke lokasi final.');
            }

            if (! $this->replaceFile($tmpPublic, $this->publicPath())) {
                // Kembalikan private key lama bila public key gagal dipindahkan.
                $this->restoreFile($this->privatePath(), $oldPrivate);
                throw new RuntimeException('Gagal memindahkan public key ke lokasi final.');
            }

            if (! windows_os()) {
                @chmod($this->privatePath(), 0600);
                @chmod($this->publicPath(), 0660);
            }
        } catch (\Throwable $e) {
            // Pastikan file lama tetap utuh.
            $this->restoreFile($this->privatePath(), $oldPrivate);
            $this->restoreFile($this->publicPath(), $oldPublic);
            throw $e;
        } finally {
            @unlink($tmpPrivate);
            @unlink($tmpPublic);
        }
    }

    public function deleteFiles(): bool
    {
        $deleted = true;

        foreach ([$this->privatePath(), $this->publicPath()] as $path) {
            if (is_file($path) && ! @unlink($path)) {
                $deleted = false;
            }
        }

        return $deleted;
    }

    public function fingerprint(string $publicPem): string
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", $publicPem))."\n";

        return hash('sha256', $normalized);
    }

    protected function replaceFile(string $tmp, string $dest): bool
    {
        if (is_file($dest) && ! @unlink($dest)) {
            return false;
        }

        return @rename($tmp, $dest);
    }

    protected function restoreFile(string $path, ?string $content): void
    {
        if ($content === null) {
            @unlink($path);
        } elseif (! is_file($path) || file_get_contents($path) !== $content) {
            @file_put_contents($path, $content, LOCK_EX);
        }
    }
}
