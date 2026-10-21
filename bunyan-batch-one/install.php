<?php

declare(strict_types=1);

if (PHP_VERSION_ID < 80200 || ! extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "PHP 8.2+ and pdo_mysql are required.\n");
    exit(1);
}
$target = getcwd().DIRECTORY_SEPARATOR.'bunyan';
if (file_exists($target)) {
    fwrite(STDERR, "Refusing to overwrite existing bunyan directory.\n");
    exit(1);
}
passthru('composer create-project laravel/laravel '.escapeshellarg($target).' "^12.0" --no-interaction --no-scripts', $code);
if ($code !== 0) {
    exit($code);
}
foreach (glob($target.'/database/migrations/*.php') as $file) {
    unlink($file);
}
$source = __DIR__.'/overlay';
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (! $file->isFile()) {
        continue;
    }
    $destination = $target.DIRECTORY_SEPARATOR.substr($file->getPathname(), strlen($source) + 1);
    if (! is_dir(dirname($destination))) {
        mkdir(dirname($destination), 0755, true);
    }
    if (! copy($file->getPathname(), $destination)) {
        throw new RuntimeException('Copy failed');
    }
}
copy($target.'/.env.bunyan.example', $target.'/.env');
copy($target.'/.env.testing.example', $target.'/.env.testing');
// Laravel 12's application timezone is UTC. Explicitly pin it for this project.
$appConfig = $target.'/config/app.php';
$config = file_get_contents($appConfig);
$config = preg_replace("/'timezone'\s*=>\s*[^,]+,/", "'timezone' => 'UTC',", $config, 1, $count);
if ($count !== 1) {
    throw new RuntimeException('Could not pin app timezone; inspect config/app.php');
}
file_put_contents($appConfig, $config);
chdir($target);
foreach (['composer dump-autoload', 'php artisan key:generate', 'php artisan key:generate --env=testing'] as $command) {
    passthru($command, $code);
    if ($code !== 0) {
        exit($code);
    }
}
echo "\nReady. Configure .env and .env.testing, create MySQL databases, then follow README.md.\n";
