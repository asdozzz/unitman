<?php

declare(strict_types=1);

namespace App\Settings\Business\Utils;

use App\Settings\Business\Port\UmeetProveryatPravaAdministratora;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Единая точка проверки роли администратора для use case модуля Settings.
 *
 * Бросает AccessDeniedHttpException, чтобы BaseExceptionListener вернул 403,
 * а не 500 (как было бы для \DomainException).
 */
final class ProverkaPravAdministratora
{
    public function __construct(private readonly UmeetProveryatPravaAdministratora $prava)
    {
    }

    /**
     * @throws AccessDeniedHttpException
     */
    public function trebovat(): void
    {
        if (!$this->prava->estAdministrator()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }
    }
}
