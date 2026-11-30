<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return function (RoutingConfigurator $routes): void {
    // Контроллер появится в следующем подзадании. До этого каталога нет,
    // и безусловный import('./Infra/Controller', 'attribute') ломал бы
    // cache:clear и загрузку phpunit.
    if (is_dir(__DIR__ . '/Infra/Controller')) {
        $routes->import('./Infra/Controller', 'attribute');
    }
};
