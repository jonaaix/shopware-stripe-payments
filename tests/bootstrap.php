<?php declare(strict_types=1);

$autoload = current(array_filter(
    [__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../../vendor/autoload.php'],
    is_file(...),
));
$loader = require $autoload ?: throw new RuntimeException('Run composer install first.');
$loader->addPsr4('Aaix\\StripePayments\\', __DIR__ . '/../src');
$loader->addPsr4('Aaix\\StripePayments\\Tests\\', __DIR__);
