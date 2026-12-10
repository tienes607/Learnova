<?php

use Illuminate\Support\Env;
use Tests\TestCase;

uses(TestCase::class);

test('database SSL options load without deprecations and preserve the CA setting', function (?string $certificateAuthority): void {
    $repository = Env::getRepository();
    $previousValue = $repository->get('MYSQL_ATTR_SSL_CA');
    $repository->set('MYSQL_ATTR_SSL_CA', $certificateAuthority ?? '');

    set_error_handler(function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }, E_DEPRECATED);

    try {
        $configuration = require base_path('config/database.php');
    } finally {
        restore_error_handler();

        if ($previousValue === null) {
            $repository->clear('MYSQL_ATTR_SSL_CA');
        } else {
            $repository->set('MYSQL_ATTR_SSL_CA', $previousValue);
        }
    }

    $sslCaOption = extension_loaded('pdo_mysql')
        ? constant(PHP_VERSION_ID >= 80400 ? 'Pdo\\Mysql::ATTR_SSL_CA' : 'PDO::MYSQL_ATTR_SSL_CA')
        : null;
    $expectedOptions = $sslCaOption !== null && $certificateAuthority !== null
        ? [$sslCaOption => $certificateAuthority]
        : [];

    expect($configuration['connections']['mysql']['options'])->toBe($expectedOptions);
    expect($configuration['connections']['mariadb']['options'])->toBe($expectedOptions);
})->with([null, '/certificates/mysql-ca.pem']);
