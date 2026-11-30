<?php

declare(strict_types=1);

namespace App\Settings;

use App\Settings\Acl\AccountAdapter;
use App\Settings\Acl\EmailAdministratoraAdapter;
use App\Settings\Business\Port\NastroikiPochtiRepository;
use App\Settings\Business\Port\UmeetPoluchatEmailAdministratora;
use App\Settings\Business\Port\UmeetProveryatPravaAdministratora;
use App\Settings\Business\Port\UmeetShifrovatParolPochty;
use App\Settings\Infra\Adapter\OpenSslShifrParolyaPochty;
use App\Settings\Infra\Repository\SqlNastroikiPochtiRepository;
use App\Settings\Infra\Service\SozdatelTransportaPochty;
use App\Settings\Infra\Service\TransportPochtyFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return function (ContainerConfigurator $configuration): void {
    $services = $configuration->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->bind('$fallbackMailerDsn', '%env(MAILER_DSN)%');

    $services->load('App\\Settings\\', './{Business,Infra,Acl}')
        ->exclude([
            './{di.php,routing.php,Migrations,Tests}',
            './Business/Command',
            './Business/Exception',
            './Business/Model',
            './Business/Port',
            './Business/ReadModel',
        ])
        ->public();

    // Порты бизнес-слоя -> реализации модуля.
    $services->set(NastroikiPochtiRepository::class, SqlNastroikiPochtiRepository::class);
    $services->set(UmeetShifrovatParolPochty::class, OpenSslShifrParolyaPochty::class);
    $services->set(UmeetProveryatPravaAdministratora::class, AccountAdapter::class);
    $services->set(UmeetPoluchatEmailAdministratora::class, EmailAdministratoraAdapter::class);
    $services->set(SozdatelTransportaPochty::class, TransportPochtyFactory::class);
};
