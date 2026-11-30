<?php

declare(strict_types=1);

namespace App\Settings\Business\Utils;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;

/**
 * Строит Symfony Mailer SMTP DSN из настроек и открытого пароля.
 *
 * - ssl  => `smtps://user:pass@host:port`;
 * - tls  => `smtp://user:pass@host:port?encryption=tls`;
 * - none => `smtp://...` без query (серверный дефолт).
 *
 * Логин и пароль URL-кодируются. Значения никогда не логируются: DSN
 * содержит открытый пароль и не должен попадать в логи/исключения.
 */
final class PostroitelDsnPochty
{
    public static function sobrat(NastroikiPochti $settings, string $plainPassword): string
    {
        $scheme = $settings->getEncryption() === ShifrovaniePochty::SSL ? 'smtps' : 'smtp';

        $userinfo = '';
        $username = $settings->getUsername();

        if ($username !== '') {
            $userinfo = rawurlencode($username);

            if ($plainPassword !== '') {
                $userinfo .= ':' . rawurlencode($plainPassword);
            }

            $userinfo .= '@';
        }

        $dsn = sprintf(
            '%s://%s%s:%d',
            $scheme,
            $userinfo,
            $settings->getHost(),
            $settings->getPort(),
        );

        if ($settings->getEncryption() === ShifrovaniePochty::TLS) {
            $dsn .= '?encryption=tls';
        }

        return $dsn;
    }
}
