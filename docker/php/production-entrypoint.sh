#!/bin/sh
set -eu
cd /var/www/html
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    storage/logs storage/app/public storage/app/temp storage/app/izin_terbit
chown -R www-data:www-data storage bootstrap/cache
exec "$@"
