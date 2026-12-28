<?php

declare(strict_types=1);

$application = __DIR__;
$logFile = $application.'/storage/logs/cron-laravel.log';
$lockFile = $application.'/storage/framework/cron-laravel.lock';

if (PHP_VERSION_ID < 80300) {
    file_put_contents(
        $logFile,
        date('c').' relaunching PHP '.PHP_VERSION." with PHP 8.3\n",
        FILE_APPEND,
    );

    passthru(
        '/usr/php83/usr/bin/php -f '.escapeshellarg(__FILE__),
        $exitCode,
    );

    exit($exitCode);
}

$cronLog = static function (string $message) use ($logFile): void {
    file_put_contents($logFile, date('c').' '.$message.PHP_EOL, FILE_APPEND);
};

$lock = fopen($lockFile, 'c');

if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

$cronLog('invoked PHP='.PHP_VERSION);

register_shutdown_function(static function () use ($cronLog): void {
    $error = error_get_last();

    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $cronLog("fatal={$error['message']} file={$error['file']} line={$error['line']}");
    }
});

try {
    require $application.'/vendor/autoload.php';
    $cronLog('autoload loaded');

    $app = require $application.'/bootstrap/app.php';
    $cronLog('application loaded');

    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $cronLog('kernel booted');

    $schedulerExit = Illuminate\Support\Facades\Artisan::call('schedule:run');
    $cronLog("scheduler={$schedulerExit}");

    if ($schedulerExit !== 0) {
        $cronLog('scheduler output='.trim(Illuminate\Support\Facades\Artisan::output()));

        exit($schedulerExit);
    }

    $workerExit = Illuminate\Support\Facades\Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => implode(',', [
            'whatsapp-send-high',
            'whatsapp-send',
            'webhook-processing',
            'campaign-dispatch',
            'contact-import',
            'reporting',
            'notifications',
            'default',
        ]),
        '--stop-when-empty' => true,
        '--tries' => 1,
        '--timeout' => 300,
        '--max-time' => 40,
    ]);

    $cronLog("worker={$workerExit}");

    exit($workerExit);
} catch (Throwable $exception) {
    $cronLog(
        'exception='.get_class($exception).
        ' message='.$exception->getMessage().
        ' file='.$exception->getFile().
        ' line='.$exception->getLine(),
    );

    exit(1);
}
