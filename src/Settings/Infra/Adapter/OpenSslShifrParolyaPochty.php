<?php

declare(strict_types=1);

namespace App\Settings\Infra\Adapter;

use App\Secrets\Business\Exception\InvalidKeyMaterial;
use App\Secrets\Business\Exception\SecretNotFound;
use App\Secrets\Business\Model\KeyPurpose;
use App\Secrets\Business\Port\EncryptionKeyProvider;
use App\Settings\Business\Port\UmeetShifrovatParolPochty;

/**
 * AES-256-GCM поверх ext-openssl для пароля SMTP.
 *
 * Формат строки: base64(nonce[12] || tag[16] || ciphertext).
 * AAD привязывает шифротекст к singleton-строке (см. NastroikiPochti::AAD_PAROLYA).
 * Ключ приходит из Secrets-модуля: KeyPurpose::MAIL_SETTINGS → MAIL_SETTINGS_KEY
 * (base64 ровно 32 байта). В сообщениях исключений нет ни ключа, ни плейнтекста.
 */
final class OpenSslShifrParolyaPochty implements UmeetShifrovatParolPochty
{
    private const CIPHER = 'aes-256-gcm';
    private const NONCE_LENGTH = 12;
    private const TAG_LENGTH = 16;

    private ?string $key = null;

    public function __construct(private readonly EncryptionKeyProvider $keys)
    {
    }

    public function zashifrovat(string $plain, string $aad): string
    {
        $key = $this->poluchitKlyuch();

        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plain,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new \DomainException('mail_settings.encrypt_failed');
        }

        return base64_encode($nonce . $tag . $ciphertext);
    }

    public function rasshifrovat(string $cipher, string $aad): string
    {
        $key = $this->poluchitKlyuch();

        $raw = base64_decode($cipher, true);

        // Строго меньше: пустой плейнтекст даёт ровно nonce + tag.
        if ($raw === false || \strlen($raw) < self::NONCE_LENGTH + self::TAG_LENGTH) {
            throw new \DomainException('mail_settings.decrypt_failed');
        }

        $nonce = substr($raw, 0, self::NONCE_LENGTH);
        $tag = substr($raw, self::NONCE_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::NONCE_LENGTH + self::TAG_LENGTH);

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
        );

        if ($plain === false) {
            throw new \DomainException('mail_settings.decrypt_failed');
        }

        return $plain;
    }

    /**
     * @throws \DomainException если ключ не задан или имеет неверный формат
     */
    private function poluchitKlyuch(): string
    {
        if ($this->key !== null) {
            return $this->key;
        }

        try {
            return $this->key = $this->keys->getEncryptionKey(KeyPurpose::MAIL_SETTINGS);
        } catch (SecretNotFound $e) {
            // Ключ не задан — фича выключена. Падаем при использовании,
            // чтобы контейнер собирался и без ключа.
            throw new \DomainException('mail_settings.key_not_configured', 0, $e);
        } catch (InvalidKeyMaterial $e) {
            throw new \DomainException('mail_settings.invalid_key', 0, $e);
        }
    }
}
