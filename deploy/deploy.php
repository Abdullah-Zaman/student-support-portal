<?php

namespace Deployer;

require 'recipe/laravel.php';

/*
 * Zero-downtime deploy. Run from your machine:
 *   DEPLOY_HOST=... DEPLOY_USER=... vendor/bin/dep deploy -f deploy/deploy.php
 * Rollback to the previous release:
 *   vendor/bin/dep rollback -f deploy/deploy.php
 */

set('application', 'student-support-portal');
set('repository', getenv('DEPLOY_REPOSITORY') ?: 'https://github.com/Abdullah-Zaman/student-support-portal.git');
set('branch', getenv('DEPLOY_BRANCH') ?: 'main');
set('keep_releases', 5);
set('http_user', 'www-data');
set('writable_mode', 'chgrp');
set('writable_use_sudo', false);
set('php_fpm_service', getenv('DEPLOY_PHP_FPM_SERVICE') ?: null);

host(getenv('DEPLOY_HOST') ?: 'production.invalid')
    ->set('remote_user', getenv('DEPLOY_USER') ?: 'deploy')
    ->set('deploy_path', '/var/www/student-support-portal');

set('shared_files', ['.env']);
set('shared_dirs', ['storage']);

task('build:frontend', function () {
    run('cd {{release_path}} && npm ci && npm run build');
});

task('db:backup', function () {
    run('bash {{release_path}}/deploy/backup-db.sh {{deploy_path}}/shared/.env {{deploy_path}}/backups');
});

task('php-fpm:reload', function () {
    if (get('php_fpm_service')) {
        run('sudo -n systemctl reload {{php_fpm_service}}');
    }
});

task('deploy', [
    'deploy:prepare',
    'deploy:vendors',
    'build:frontend',
    'artisan:storage:link',
    'db:backup',
    'artisan:migrate',
    'artisan:optimize',
    'deploy:publish',
    'php-fpm:reload',
    'artisan:queue:restart',
]);

after('rollback', 'php-fpm:reload');
after('rollback', 'artisan:queue:restart');
