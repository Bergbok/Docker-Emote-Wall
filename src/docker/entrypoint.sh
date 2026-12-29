#!/bin/bash
set -eo pipefail

php /usr/local/lib/emote-wall/configure.php

exec docker-php-entrypoint "$@"
