FROM php:8.5-apache

RUN a2enmod rewrite headers \
	&& mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY src/docker/php.ini $PHP_INI_DIR/conf.d/emote-wall.ini
COPY src/docker/apache.conf /etc/apache2/sites-available/000-default.conf

# the Twitch parts of the upstream auth server, plus the fixes they need to work
# outside of realityripple.com
COPY src/auth/data/example_addr.json /var/www/data/
COPY src/auth/inc/ /var/www/inc/
COPY src/auth/ht/t/ /var/www/ht/t/
COPY src/auth/html/login.php /var/www/html/
COPY src/auth/html/t/ /var/www/html/t/
COPY src/patches/ /tmp/patches/
RUN cd /var/www \
	&& for p in /tmp/patches/*.patch; do patch -p1 --fuzz=0 --no-backup-if-mismatch < "$p" || exit 1; done \
	&& rm -r /tmp/patches \
	&& chown www-data:www-data data

COPY public/ /var/www/html/
# EmoteWall.html is your own configured wall, and optional
COPY src/client/emotes.html EmoteWall.htm[l] /wall/
COPY src/docker/configure.php /usr/local/lib/emote-wall/
COPY --chmod=755 src/docker/entrypoint.sh /entrypoint.sh

WORKDIR /var/www/html
EXPOSE 80
HEALTHCHECK --interval=60s --timeout=5s --start-period=10s CMD curl -fsS -o /dev/null http://localhost/feedback

ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]
