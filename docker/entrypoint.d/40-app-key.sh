#!/bin/sh
# Runs before 50-laravel-automations.sh, which migrates and caches the configuration
artisan="${APP_BASE_DIR:-/var/www/html}/artisan"
# A restarted container still has its cached configuration, which can name a key whose file is gone
php "$artisan" config:clear && php "$artisan" app-key:ensure
