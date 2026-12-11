<?php

namespace Deployer;

use Symfony\Component\Console\Input\InputOption;

require 'recipe/laravel.php';

option('notest', null, InputOption::VALUE_NONE, 'Пропустить запуск тестов перед деплоем');

// ==================== Config ====================
set('application', 'trello-bot');
set('repository', 'https://github.com/eugenefilter/trello-bot.git');
set('keep_releases', 5);

set('bin/php', '/opt/php84/bin/php');
set('bin/composer', '{{bin/php}} /usr/local/bin/composer');
set('composer_options', '--prefer-dist --no-progress --no-interaction --no-dev --optimize-autoloader');

set('writable_mode', 'chmod');

// ==================== Hosts ====================
host('production')
    ->setHostname('95.216.4.234')
    ->setRemoteUser('itsell')
    ->setDeployPath('/var/www/itsell/data/www/trello-bot.com')
    ->set('http_user', 'itsell')
    ->set('branch', fn () => runLocally('git rev-parse --abbrev-ref HEAD'));

// ==================== Tasks ====================
task('phpunit', function () {
    if (input()->getOption('notest')) {
        writeln('⏭ Пропуск тестов (--notest)');

        return;
    }

    runLocally('php artisan config:clear && php artisan test --compact', ['timeout' => 900]);
});

/**
 * Фронтенд собирается локально и заливается в релиз: на сервере node не нужен.
 */
task('assets:build', function () {
    runLocally('npm install --no-audit --no-fund --no-package-lock && npm run build', ['timeout' => 600]);
    upload('public/build/', '{{release_path}}/public/build/');
});

task('artisan:filament:assets', artisan('filament:assets'));
task('artisan:telegram:sync-commands', artisan('telegram:sync-commands'));

// ==================== Hooks ====================
before('deploy', 'phpunit');
after('deploy:update_code', 'assets:build');
after('artisan:migrate', 'artisan:filament:assets');
after('deploy:symlink', 'artisan:horizon:terminate');
after('deploy:symlink', 'artisan:queue:restart');
after('deploy:symlink', 'artisan:telegram:sync-commands');
after('deploy:failed', 'deploy:unlock');
