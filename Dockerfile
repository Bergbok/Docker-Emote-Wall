FROM php:8.5-apache

RUN apt-get update && apt-get install -y \
	cron \
    curl \
    jq \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite

COPY src/docker/apache.conf /etc/apache2/sites-enabled/000-default.conf

COPY src/auth/ /var/www/
COPY src/patches/ /tmp/patches/
RUN cd /var/www \
	&& for p in /tmp/patches/*.patch; do patch -p1 --fuzz=0 --no-backup-if-mismatch < "$p" || exit 1; done \
	&& rm -r /tmp/patches

WORKDIR /var/www/html

COPY src/docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]
