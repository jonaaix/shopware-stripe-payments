<?php declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('../../Administration/*Controller.php', 'attribute');
    $routes->import('../../Webhook/*Controller.php', 'attribute');
};
